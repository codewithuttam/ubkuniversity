<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Read side of the "Complete Fees Collection (With Head)" report.
 *
 * Only reads existing tables: the collection tables (fee_receipt,
 * student_fees_master, student_trasport_fees_master, admission_payments)
 * and the Fees Master setup (fee_groups_feetype, fee_groups, feetype) for
 * the group of every head. Nothing is written; the per-head split of each
 * receipt is done in FeesHeadCollectionReportService.
 *
 * Docs: docs/api/Complete-fees-collection-Withhead.md
 */
class FeesHeadCollectionModel extends CI_Model
{
    public function getBranchName(int $branchID): string
    {
        $row = $this->db->select('branch_name')->where('branch_id', $branchID)->get('branch')->row_array();

        return (string) ($row['branch_name'] ?? '');
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function getFeeTypes(int $branchID): array
    {
        return $this->db
            ->select('id, type, code, fees_duration, is_active')
            ->where('fk_branchID', $branchID)
            ->order_by('id', 'ASC')
            ->get('feetype')
            ->result_array();
    }

    /**
     * Fee groups created by the school (any names).
     *
     * @return array<int,array<string,mixed>>
     */
    public function getFeeGroups(int $branchID): array
    {
        return $this->db
            ->select('id, name')
            ->where('fk_branchID', $branchID)
            ->order_by('id', 'ASC')
            ->get('fee_groups')
            ->result_array();
    }

    /**
     * Distinct (group, fee type) pairs set up in Fees Master, optionally for
     * one session/class - used to show zero columns for heads not collected.
     *
     * @return array<int,array{group_id:int,feetype_id:int}>
     */
    public function getFeesMasterHeads(int $branchID, ?int $sessionID, ?int $classID): array
    {
        $this->db
            ->distinct()
            ->select('fees_group_id, feetype_id')
            ->where('fk_branchID', $branchID)
            ->where('feetype_id IS NOT NULL', null, false);
        if ($sessionID !== null) {
            $this->db->where('session_id', $sessionID);
        }
        if ($classID !== null) {
            $this->db->where('class_id', $classID);
        }

        $out = [];
        foreach ($this->db->get('fee_groups_feetype')->result_array() as $row) {
            $out[] = ['group_id' => (int) $row['fees_group_id'], 'feetype_id' => (int) $row['feetype_id']];
        }

        return $out;
    }

    /**
     * Fees master receipts and their "partially_paid" balance receipts in
     * the date range, with the student's class/section for that session.
     *
     * @param array{session_id:?int,class_id:?int,section_id:?int,payment_modes:array<int,string>} $filters
     * @return array<int,array<string,mixed>>
     */
    public function getReceipts(int $branchID, string $fromDate, string $toDate, array $filters): array
    {
        $sql = "SELECT r.id, r.receipt_no, r.receipt_date, r.receipt_amount, r.total_payable_amount,
                       r.fees_discount, r.total_fine, r.due_amount, r.payment_mode, r.payment_status,
                       r.receipt_type, r.parent_recipt_id, r.TxnId, r.fk_student_id, r.academy_session_id,
                       TRIM(CONCAT(IFNULL(s.firstname, ''), ' ', IFNULL(s.lastname, ''))) AS student_name,
                       s.admission_no, ss.class_id, c.class AS class_name, ss.section_id, sec.section AS section_name
                FROM fee_receipt r
                JOIN students s ON s.id = r.fk_student_id
                LEFT JOIN student_session ss ON ss.id = (
                    SELECT MAX(ss2.id) FROM student_session ss2
                    WHERE ss2.student_id = r.fk_student_id AND ss2.session_id = r.academy_session_id
                )
                LEFT JOIN classes c ON c.id = ss.class_id
                LEFT JOIN sections sec ON sec.id = ss.section_id
                WHERE r.fk_branchID = ?
                  AND r.receipt_date BETWEEN ? AND ?
                  AND r.receipt_type IN ('Fees_master', 'partially_paid')";
        $binds = [$branchID, $fromDate, $toDate];

        if ($filters['session_id'] !== null) {
            $sql .= ' AND r.academy_session_id = ?';
            $binds[] = $filters['session_id'];
        }
        if ($filters['class_id'] !== null) {
            $sql .= ' AND ss.class_id = ?';
            $binds[] = $filters['class_id'];
        }
        if ($filters['section_id'] !== null) {
            $sql .= ' AND ss.section_id = ?';
            $binds[] = $filters['section_id'];
        }
        if ($filters['payment_modes'] !== []) {
            $sql .= ' AND r.payment_mode IN ?';
            $binds[] = $filters['payment_modes'];
        }

        $sql .= ' ORDER BY r.receipt_date ASC, r.id ASC';

        return $this->db->query($sql, $binds)->result_array();
    }

    /**
     * Minimal receipt rows used to walk partially_paid -> parent chains.
     *
     * @param array<int,int> $ids
     * @return array<int,array<string,mixed>> keyed by id
     */
    public function getReceiptsByIds(int $branchID, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = $this->db
            ->select('id, receipt_type, parent_recipt_id, receipt_amount, total_payable_amount, fees_discount, total_fine')
            ->where('fk_branchID', $branchID)
            ->where_in('id', $ids)
            ->get('fee_receipt')
            ->result_array();

        return array_column($rows, null, 'id');
    }

    /**
     * Gross head amounts per receipt, summed per (fee group, fee type) as
     * assigned in Fees Master for the collected row.
     *
     * @param array<int,int> $receiptIds
     * @return array<int,array<int,array{group_id:int,feetype_id:int,amount:float,late_fine:float}>> receipt id => heads
     */
    public function getHeadAmounts(array $receiptIds): array
    {
        if ($receiptIds === []) {
            return [];
        }

        $rows = $this->db
            ->select('m.fk_receipt_id, fgf.fees_group_id, fgf.feetype_id, SUM(m.amount) AS amount, SUM(m.late_fine) AS late_fine', false)
            ->from('student_fees_master m')
            ->join('fee_groups_feetype fgf', 'fgf.id = m.fee_session_group_id')
            ->where_in('m.fk_receipt_id', $receiptIds)
            ->group_by(['m.fk_receipt_id', 'fgf.fees_group_id', 'fgf.feetype_id'])
            ->get()
            ->result_array();

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['fk_receipt_id']][] = [
                'group_id'   => (int) $row['fees_group_id'],
                'feetype_id' => (int) $row['feetype_id'],
                'amount'     => (float) $row['amount'],
                'late_fine'  => (float) $row['late_fine'],
            ];
        }

        return $out;
    }

    /**
     * @param array<int,int> $receiptIds
     * @return array<int,array{amount:float,late_fine:float}> receipt id => sums
     */
    public function getTransportAmounts(array $receiptIds): array
    {
        if ($receiptIds === []) {
            return [];
        }

        $rows = $this->db
            ->select('fk_receipt_id, SUM(amount) AS amount, SUM(late_fine) AS late_fine', false)
            ->where_in('fk_receipt_id', $receiptIds)
            ->group_by('fk_receipt_id')
            ->get('student_trasport_fees_master')
            ->result_array();

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['fk_receipt_id']] = [
                'amount'    => (float) $row['amount'],
                'late_fine' => (float) $row['late_fine'],
            ];
        }

        return $out;
    }

    /**
     * Successful online-admission payments (application / admission /
     * registration fee) in the date range. A later refund does not reduce
     * the row - the money was still received on paid_at.
     *
     * @param array{session_id:?int,class_id:?int,section_id:?int,payment_modes:array<int,string>} $filters
     * @return array<int,array<string,mixed>>
     */
    public function getAdmissionPayments(int $branchID, string $fromDate, string $toDate, array $filters): array
    {
        if (!$this->db->table_exists('admission_payments') || !$this->db->table_exists('admission_applications')) {
            return [];
        }

        $sql = "SELECT p.id, p.receipt_no, DATE(p.paid_at) AS receipt_date, p.amount, IFNULL(p.refund_amount, 0) AS refund_amount,
                       p.fee_type, p.payment_method, p.status, p.gateway_txn_id, p.reference_no,
                       a.application_no, a.student_name, a.class_id, c.class AS class_name, a.section_id,
                       sec.section AS section_name, a.converted_student_id
                FROM admission_payments p
                JOIN admission_applications a ON a.id = p.application_id
                LEFT JOIN classes c ON c.id = a.class_id
                LEFT JOIN sections sec ON sec.id = a.section_id
                WHERE p.fk_branchID = ?
                  AND p.status IN ('success', 'refunded')
                  AND p.paid_at >= ? AND p.paid_at < DATE_ADD(?, INTERVAL 1 DAY)";
        $binds = [$branchID, $fromDate, $toDate];

        if ($filters['session_id'] !== null) {
            $sql .= ' AND a.session_id = ?';
            $binds[] = $filters['session_id'];
        }
        if ($filters['class_id'] !== null) {
            $sql .= ' AND a.class_id = ?';
            $binds[] = $filters['class_id'];
        }
        if ($filters['section_id'] !== null) {
            $sql .= ' AND a.section_id = ?';
            $binds[] = $filters['section_id'];
        }

        $sql .= ' ORDER BY p.paid_at ASC, p.id ASC';

        return $this->db->query($sql, $binds)->result_array();
    }

}
