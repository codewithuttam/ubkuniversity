<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Centralized Accounting Service for Double Entry Bookkeeping
 * Handles Payment, Receipt, Journal, and Contra vouchers.
 */
class AccountingService
{
    /** @var CI_Controller */
    protected $ci;

    public function __construct()
    {
        $this->ci =& get_instance();
        $this->ci->load->model('Account_model');
    }

    /**
     * Create a new voucher with multiple entries
     * 
     * @param array $data Voucher data
     * @return int Voucher ID
     * @throws Exception If validation fails
     */
    public function createVoucher(array $data)
    {
        // 1. Basic validation
        if (empty($data['voucher_type'])) {
            throw new Exception('Voucher type is required');
        }
        if (empty($data['date'])) {
            throw new Exception('Transaction date is required');
        }
        if (empty($data['branch_id'])) {
            throw new Exception('Branch ID is required');
        }
        if (empty($data['created_by'])) {
            throw new Exception('Created by is required');
        }
        if (empty($data['entries']) || count($data['entries']) < 2) {
            throw new Exception('Voucher must have at least two entries');
        }

        // 2. Validate double entry (debit = credit)
        $total_debit = 0;
        $total_credit = 0;
        foreach ($data['entries'] as $entry) {
            if ($entry['entry_type'] == 'Dr') {
                $total_debit += $entry['amount'];
            } else if ($entry['entry_type'] == 'Cr') {
                $total_credit += $entry['amount'];
            }
        }

        if (abs($total_debit - $total_credit) > 0.001) {
            throw new Exception("Debit ($total_debit) and Credit ($total_credit) do not match");
        }

        if ($total_debit <= 0) {
            throw new Exception("Transaction amount must be greater than zero");
        }

        // 3. Start transaction
        $this->ci->db->trans_start();
        try {
            // 4. Get active academic year
            $academic_year = $this->ci->Account_model->get_active_academic_year($data['branch_id']);
            if (!$academic_year) {
                throw new Exception('Active academic year not found');
            }

            // 5. Generate voucher number
            $voucher_no = $this->ci->Account_model->generate_voucher_no(
                $data['voucher_type'],
                $data['branch_id']
            );

            // 6. Insert voucher master
            $voucher_master = [
                'voucher_no' => $voucher_no,
                'voucher_type' => $data['voucher_type'],
                'transaction_date' => $data['date'],
                'fiscal_year_id' => $academic_year['id'],
                'narration' => $data['narration'] ?? '',
                'reference_module' => $data['reference_module'] ?? null,
                'reference_id' => $data['reference_id'] ?? null,
                'payment_mode_id' => $data['payment_mode_id'] ?? null,
                'branch_id' => $data['branch_id'],
                'created_by' => $data['created_by']
            ];

            $voucher_id = $this->ci->Account_model->insert_voucher($voucher_master);

            // 7. Insert voucher entries
            $this->ci->Account_model->insert_entries($data['entries'], $voucher_id);

            // 8. Log transaction - Safe IP address retrieval to avoid deprecation warning
            $ip_address = '';
            if (isset($_SERVER['HTTP_X_FORWARDED_FOR']) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
                $ip_address = $_SERVER['HTTP_X_FORWARDED_FOR'];
            } elseif (isset($_SERVER['HTTP_CLIENT_IP']) && !empty($_SERVER['HTTP_CLIENT_IP'])) {
                $ip_address = $_SERVER['HTTP_CLIENT_IP'];
            } elseif (isset($_SERVER['REMOTE_ADDR']) && !empty($_SERVER['REMOTE_ADDR'])) {
                $ip_address = $_SERVER['REMOTE_ADDR'];
            }
            
            $this->ci->Account_model->log_transaction([
                'voucher_id' => $voucher_id,
                'action' => 'CREATE',
                'payload' => json_encode($data),
                'user_id' => $data['created_by'],
                'ip_address' => $ip_address
            ]);

            // 9. Commit transaction
            $this->ci->db->trans_complete();

            if ($this->ci->db->trans_status() === FALSE) {
                throw new Exception('Database transaction failed');
            }

            return $voucher_id;
        } catch (Exception $e) {
            $this->ci->db->trans_rollback();
            throw $e;
        }
    }
}
