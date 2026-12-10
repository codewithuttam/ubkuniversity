<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Permanently removes a student and every row that belongs to them from the
 * tenant database: sessions, attendance, fees + receipts + their accounting
 * vouchers, exams, homework, library, hostel, transport, certificates, app login.
 *
 * Shared/master data (classes, fee groups, books, beds, assets, online admission
 * applications) is kept; only the student's link to it is released.
 *
 * Tables that only exist on some tenants (hostel, certificates, library cards...)
 * are skipped when missing. Everything runs in one transaction.
 */
class StudentPermanentDeleteService
{
    private const AUDIT_MODULE = 'student_permanent_delete';

    /** account_vouchers.reference_module values whose reference_id is a fee_receipt.id */
    private const RECEIPT_VOUCHER_MODULES = ['fees_master', 'fees_master_due', 'admission_due', 'library_fine', 'store_sale'];

    private const PROFILE_DIR = 'uploads/student/profile/';
    private const HOMEWORK_DIR = 'uploads/student/homework/';

    protected $ci;
    protected $db;

    /** @var array<string,bool> */
    private array $tableCache = [];

    /** @var array<string,int> rows removed per table */
    private array $deleted = [];

    public function __construct()
    {
        $this->ci =& get_instance();
        $this->db = $this->ci->db;
    }

    /**
     * @return array{student: array<string,mixed>, deleted: array<string,int>, files_removed: int}
     * @throws RuntimeException code = HTTP status
     */
    public function delete(int $studentId, int $branchId, int $userId, string $userType): array
    {
        $student = $this->db->select('id, firstname, lastname, admission_no, ec_no, image, signature, is_active')
            ->from('students')
            ->where('id', $studentId)
            ->where('created_by', $branchId)
            ->get()->row_array();
        if (!$student) {
            throw new RuntimeException('Student not found', 404);
        }
        if ($student['is_active'] !== 'no') {
            throw new RuntimeException('Deactivate (delete) the student first, then delete permanently', 409);
        }
        $this->ci->load->helper('university_usage_helper');
        if (university_uses_student($this->db, $studentId)) {
            throw new RuntimeException('This student has a university record (enrolment, registrations). Change the university status instead of deleting the student.', 409);
        }

        $this->deleted = [];
        $files = [];

        // Turn off CI's die-on-error so a failed query can roll the whole delete back.
        $dbDebug = $this->db->db_debug;
        $this->db->db_debug = false;
        $this->db->trans_begin();
        try {
            $files = $this->purge($studentId);

            $this->db->insert('activity_logs', [
                'user_id'     => $userId,
                'user_type'   => $userType,
                'module'      => self::AUDIT_MODULE,
                'action_type' => 'DELETE',
                'record_id'   => $studentId,
                'changes'     => json_encode([
                    'student' => [
                        'name'         => trim($student['firstname'] . ' ' . $student['lastname']),
                        'admission_no' => $student['admission_no'],
                        'ec_no'        => $student['ec_no'],
                    ],
                    'deleted' => $this->deleted,
                ]),
                'remarks'     => 'Student permanently deleted',
                'ip_address'  => $this->ci->input->ip_address(),
                'created_at'  => date('Y-m-d H:i:s'),
            ]);

            if ($this->db->trans_status() === false) {
                throw new RuntimeException('Database error: ' . ($this->db->error()['message'] ?? 'unknown'), 500);
            }
            $this->db->trans_commit();
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            $this->db->db_debug = $dbDebug;
            log_message('error', 'StudentPermanentDeleteService: ' . $e->getMessage());
            throw $e instanceof RuntimeException ? $e : new RuntimeException('Failed to delete student', 500, $e);
        }
        $this->db->db_debug = $dbDebug;

        // Files go only after the rows are committed.
        $files = array_merge($files, [self::PROFILE_DIR . $student['image'], self::PROFILE_DIR . $student['signature']]);
        $removed = 0;
        foreach ($files as $file) {
            if (basename($file) !== '' && is_file(FCPATH . $file) && @unlink(FCPATH . $file)) {
                $removed++;
            }
        }

        return [
            'student'       => ['id' => $studentId, 'name' => trim($student['firstname'] . ' ' . $student['lastname']), 'admission_no' => $student['admission_no']],
            'deleted'       => $this->deleted,
            'files_removed' => $removed,
        ];
    }

    /**
     * @return string[] uploaded files to remove after commit
     */
    private function purge(int $studentId): array
    {
        $sid = [$studentId];

        // ---- collect ids of the student's dependent records ----
        $sessionIds     = $this->ids('student_session', 'id', 'student_id', $sid);
        $receiptIds     = $this->ids('fee_receipt', 'id', 'fk_student_id', $sid);
        $admissionIds   = $this->ids('admission_details', 'id', 'student_id', $sid);
        $routeIds       = $this->ids('student_transport_routes', 'id', 'fk_student_id', $sid);
        $hostelFeeIds   = $this->ids('hostel_fee_transactions', 'id', 'student_id', $sid);
        $depositIds     = $this->ids('hostel_security_deposits', 'id', 'student_id', $sid);
        $activeBedIds   = $this->ids('hostel_allocations', 'bed_id', 'student_id', $sid, ['status' => 'active']);
        $memberIds      = $this->ids('libarary_members', 'id', 'member_id', $sid, ['member_type' => 'student']);
        $bookIssueIds   = $this->ids('book_issues', 'id', 'member_id', $sid);
        $examMarkIds    = $this->ids('exam_type_marks', 'id', 'student_id', $sid);
        $homeworkIds    = $this->ids('homework_evaluation', 'id', 'student_id', $sid);
        $certRequestIds = $this->ids('certificate_requests', 'id', 'entity_id', $sid, ['entity_type' => 'student']);
        $certIssuedIds  = $this->ids('certificate_issued', 'id', 'entity_id', $sid, ['entity_type' => 'student']);

        $homeworkFiles = array_map(
            static fn($f) => self::HOMEWORK_DIR . $f,
            $this->ids('submitted_homework', 'file', 'homework_evaluation_id', $homeworkIds)
        );

        $transactionIds = array_merge(
            $this->ids('transaction_fee_collection', 'fk_transaction_id', 'student_id', $sid),
            $this->ids('transaction_fee_collection', 'fk_transaction_id', 'receipt_id', $receiptIds),
            $this->ids('transaction_store', 'fk_transaction_id', 'student_id', $sid),
            $this->ids('transaction_store', 'fk_transaction_id', 'receipt_id', $receiptIds),
            $this->ids('transaction_transport', 'transaction_id', 'receipt_id', $receiptIds),
            $this->ids('transaction_transport', 'transaction_id', 'student_route_id', $routeIds)
        );

        $voucherIds = array_merge(
            $this->ids('account_vouchers', 'id', 'reference_id', $receiptIds, ['reference_module' => self::RECEIPT_VOUCHER_MODULES]),
            $this->ids('account_vouchers', 'id', 'reference_id', $admissionIds, ['reference_module' => 'admission']),
            $this->ids('account_vouchers', 'id', 'reference_id', $hostelFeeIds, ['reference_module' => 'hostel_fee']),
            $this->ids('hostel_fee_transactions', 'voucher_id', 'student_id', $sid),
            $this->ids('hostel_fee_receipts', 'voucher_id', 'student_id', $sid),
            $this->ids('hostel_security_deposit_transactions', 'voucher_id', 'deposit_id', $depositIds)
        );

        // ---- accounting: vouchers posted for this student's receipts ----
        $this->remove('account_transaction_logs', 'voucher_id', $voucherIds);
        $this->remove('voucher_entries', 'voucher_id', $voucherIds);
        $this->remove('account_vouchers', 'id', $voucherIds);

        // ---- cash/bank transaction rows behind the receipts ----
        $this->remove('transaction_fee_collection', 'student_id', $sid);
        $this->remove('transaction_fee_collection', 'receipt_id', $receiptIds);
        $this->remove('transaction_store', 'student_id', $sid);
        $this->remove('transaction_store', 'receipt_id', $receiptIds);
        $this->remove('transaction_transport', 'receipt_id', $receiptIds);
        $this->remove('transaction_transport', 'student_route_id', $routeIds);
        $this->remove('transactions', 'id', $this->unreferencedTransactions($transactionIds));

        // ---- library ----
        $this->remove('libary_fine', 'fk_bookIssed_id', $bookIssueIds);
        $this->remove('libary_fine', 'fk_receipt_id', $receiptIds);
        $this->remove('library_book_renewals', 'book_issue_id', $bookIssueIds);
        $this->remove('library_book_renewals', 'member_id', $sid);
        $this->remove('book_issues', 'id', $bookIssueIds);
        $this->remove('library_card_number_audit', 'membership_id', $memberIds);
        $this->remove('library_cards', 'membership_id', $memberIds);
        $this->remove('library_cards', 'active_membership_id', $memberIds);
        $this->remove('libarary_members', 'id', $memberIds);

        // ---- fees, store sales, admission/EMI, payment gateway ----
        $this->remove('student_fees_master', 'student_id', $sid);
        $this->remove('student_fees_master', 'fk_receipt_id', $receiptIds);
        $this->remove('student_trasport_fees_master', 'fk_student_id', $sid);
        $this->remove('student_trasport_fees_master', 'fk_receipt_id', $receiptIds);
        $this->remove('sell_product', 'student_id', $sid);
        $this->remove('sell_product', 'fk_receipt_id', $receiptIds);
        $this->remove('fee_receipt', 'id', $receiptIds);
        $this->remove('emi', 'fk_student_id', $sid);
        $this->remove('admission_fees_details', 'fk_admission_details_id', $admissionIds);
        $this->remove('admission_details', 'id', $admissionIds);
        $this->remove('before_paymentgateway', 'student_id', $sid);

        // ---- exams / report cards ----
        $this->remove('exam_practical', 'fk_exam_type_marks_id', $examMarkIds);
        $this->remove('subject_assessment_marks', 'fk_exam_type_marks_id', $examMarkIds);
        $this->remove('exam_type_marks', 'id', $examMarkIds);
        $this->remove('coscholastic_marks', 'fk_student_id', $sid);
        $this->remove('exammgmt_marks', 'student_id', $sid);
        $this->remove('exammgmt_co_scholastic_marks', 'student_id', $sid);
        $this->remove('exammgmt_remarks', 'student_id', $sid);
        $this->remove('exammgmt_ptm_attendance', 'student_id', $sid);
        $this->remove('student_exam_remarks', 'fk_student_id', $sid);
        $this->remove('report_card_snapshots', 'student_id', $sid);
        $this->remove('report_card_generations', 'student_id', $sid);

        // ---- homework ----
        $this->remove('submitted_homework', 'homework_evaluation_id', $homeworkIds);
        $this->remove('homework_evaluation', 'id', $homeworkIds);

        // ---- hostel (free the bed the student currently occupies) ----
        if ($activeBedIds && $this->tableExists('hostel_beds')) {
            $this->db->where_in('id', $activeBedIds)->where('status', 'occupied')
                ->update('hostel_beds', ['status' => 'available']);
            $this->assertOk('hostel_beds');
        }
        $this->remove('hostel_security_deposit_transactions', 'deposit_id', $depositIds);
        foreach ([
            'hostel_security_deposits', 'hostel_fee_receipts', 'hostel_fee_transactions', 'hostel_settlements',
            'hostel_exits', 'hostel_transfers', 'hostel_mess_enrollments', 'hostel_inventory_assignments',
            'hostel_attendance', 'hostel_leaves', 'hostel_outpasses', 'hostel_visitors', 'hostel_complaints',
            'hostel_allocations', 'hostel_applications',
        ] as $table) {
            $this->remove($table, 'student_id', $sid);
        }

        // ---- certificates ----
        $this->remove('certificate_verification_tokens', 'issued_id', $certIssuedIds);
        $this->remove('certificate_approvals', 'request_id', $certRequestIds);
        $this->remove('certificate_audit_logs', 'request_id', $certRequestIds);
        $this->remove('certificate_issued', 'id', $certIssuedIds);
        $this->remove('certificate_issued', 'request_id', $certRequestIds);
        $this->remove('certificate_requests', 'id', $certRequestIds);
        $this->remove('transfer_certificate', 'student_id', $sid);

        // ---- attendance, transport, communication, misc ----
        $this->remove('student_attendences', 'student_session_id', $sessionIds);
        $this->remove('sub_wise_attendance', 'student_id', $sid);
        $this->remove('subject_attendance_details', 'student_id', $sid);
        $this->remove('student_transport_routes', 'id', $routeIds);
        $this->remove('assign_extracurricular', 'fk_student_id', $sid);
        $this->remove('individual_message', 'student_id', $sid);
        $this->remove('individual_notice', 'fk_student_id', $sid);
        $this->remove('notification_table', 'student_id', $sid);
        $this->remove('student_authorized_persons', 'fk_student_id', $sid);
        $this->remove('student_gatepass', 'fk_student_id', $sid);
        $this->remove('student_health_report', 'fk_student_id', $sid);
        $this->remove('student_sibling', 'student_id', $sid);
        $this->remove('student_sibling', 'sibling_student_id', $sid);
        $this->remove('student_subject_not_assigned', 'fk_student_id', $sid);
        $this->remove('student_history', 'student_id', $sid);
        $this->remove('asset_allocations', 'student_id', $sid);
        $this->remove('admission_conversion_logs', 'student_id', $sid);

        // Shared records: keep them, drop the link to this student.
        if ($this->tableExists('assets')) {
            $this->db->where('current_student_id', $studentId)
                ->update('assets', ['current_student_id' => null, 'status' => 'available']);
            $this->assertOk('assets');
        }
        if ($this->tableExists('admission_applications')) {
            $this->db->where('converted_student_id', $studentId)
                ->update('admission_applications', ['converted_student_id' => null]);
            $this->assertOk('admission_applications');
        }

        // ---- app login, sessions, and finally the student ----
        $this->remove('users', 'user_id', $sid);
        $this->remove('student_session', 'id', $sessionIds);
        $this->remove('students', 'id', $sid);

        return $homeworkFiles;
    }

    /**
     * Distinct non-empty values of $column for rows where $whereColumn IN $values.
     *
     * @param array<string,mixed> $extraWhere value may be an array (WHERE IN)
     * @return array<int,mixed>
     */
    private function ids(string $table, string $column, string $whereColumn, array $values, array $extraWhere = []): array
    {
        if (!$values || !$this->tableExists($table)) {
            return [];
        }
        $this->db->select($column)->distinct()->from($table)->where_in($whereColumn, $values);
        foreach ($extraWhere as $col => $val) {
            is_array($val) ? $this->db->where_in($col, $val) : $this->db->where($col, $val);
        }
        $query = $this->db->get();
        if ($query === false) {
            $this->assertOk($table);
        }

        return array_values(array_filter(
            array_column($query->result_array(), $column),
            static fn($v) => $v !== null && $v !== '' && $v !== '0' && $v !== 0
        ));
    }

    private function remove(string $table, string $column, array $values): void
    {
        $values = array_values(array_unique($values));
        if (!$values || !$this->tableExists($table)) {
            return;
        }
        $this->db->where_in($column, $values)->delete($table);
        $this->assertOk($table);

        $count = $this->db->affected_rows();
        if ($count > 0) {
            $this->deleted[$table] = ($this->deleted[$table] ?? 0) + $count;
        }
    }

    /**
     * Transaction ids no longer used by any other fee/store/transport/income/expense row.
     */
    private function unreferencedTransactions(array $transactionIds): array
    {
        $transactionIds = array_values(array_unique($transactionIds));
        if (!$transactionIds) {
            return [];
        }
        $stillUsed = array_merge(
            $this->ids('transaction_fee_collection', 'fk_transaction_id', 'fk_transaction_id', $transactionIds),
            $this->ids('transaction_store', 'fk_transaction_id', 'fk_transaction_id', $transactionIds),
            $this->ids('transaction_transport', 'transaction_id', 'transaction_id', $transactionIds),
            $this->ids('transaction_income', 'fk_transaction_id', 'fk_transaction_id', $transactionIds),
            $this->ids('transaction_expense', 'fk_transaction_id', 'fk_transaction_id', $transactionIds)
        );

        return array_values(array_diff($transactionIds, $stillUsed));
    }

    private function tableExists(string $table): bool
    {
        return $this->tableCache[$table] ??= $this->db->table_exists($table);
    }

    private function assertOk(string $table): void
    {
        $error = $this->db->error();
        if (!empty($error['code'])) {
            throw new RuntimeException("Failed to delete student data from {$table}: " . $error['message'], 500);
        }
    }
}
