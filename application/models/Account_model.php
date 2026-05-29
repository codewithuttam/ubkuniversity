<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Account_model extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    /**
     * Get active academic year
     *
     * @param int|null $branch_id
     * @return array|null
     */
    public function get_active_academic_year($branch_id = null)
    {
        $this->db->select('*');
        $this->db->from('academy_years');
        $this->db->where('academy_years.status', 'Active');
        $this->db->order_by('academy_years.id', 'DESC');
        return $this->db->get()->row_array();
    }

    /**
     * Generate next voucher number
     */
    public function generate_voucher_no($type, $branch_id)
    {
        $prefix_map = [
            'Journal' => 'JV',
            'Payment' => 'PV',
            'Receipt' => 'RV',
            'Contra' => 'CV'
        ];
        $prefix = isset($prefix_map[$type]) ? $prefix_map[$type] : 'JV';
        $this->db->select('MAX(id) as last_id');
        $this->db->where('voucher_type', $type);
        $this->db->where('branch_id', $branch_id);
        $query = $this->db->get('account_vouchers');
        $row = $query->row_array();
        $next_id = ($row['last_id'] ?? 0) + 1;
        return $prefix . '-' . date('Ymd') . '-' . str_pad($next_id, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Insert voucher master record
     */
    public function insert_voucher($data)
    {
        $this->db->insert('account_vouchers', $data);
        return $this->db->insert_id();
    }

    /**
     * Insert voucher entries (double entry)
     */
    public function insert_entries($entries, $voucher_id)
    {
        $entry_data = [];
        foreach ($entries as $entry) {
            $entry_data[] = [
                'voucher_id' => $voucher_id,
                'ledger_id' => $entry['ledger_id'],
                'amount' => $entry['amount'],
                'entry_type' => $entry['entry_type'],
                'line_narration' => $entry['line_narration'] ?? ''
            ];
        }
        return $this->db->insert_batch('voucher_entries', $entry_data);
    }

    /**
     * Log transaction audit trail
     *
     * @param array $data
     * @return bool
     */
    public function log_transaction(array $data)
    {
        return $this->db->insert('account_transaction_logs', $data);
    }

    /**
     * Get system ledgers for branch
     */
    public function get_system_ledgers($branch_id)
    {
        $this->db->where('is_system', 1);
        $this->db->where('branch_id', $branch_id);
        return $this->db->get('account_ledgers')->result_array();
    }

    /**
     * Get payment mode ID by name
     *
     * @param string $name
     * @param bool $active_only
     * @return int
     */
    public function get_payment_mode_id_by_name($name, $active_only = true)
    {
        $this->db->select('*');
        $this->db->from('payment_modes');
        $this->db->where('LOWER(payment_modes.name)', strtolower($name));
        if ($active_only) {
            $this->db->where('payment_modes.status', 'active');
        }
        $row = $this->db->get()->row_array();
        return $row ? (int)$row['id'] : 1; // Default to cash
    }

    /**
     * Get ledger by name and optionally by group nature
     *
     * @param string $name
     * @param int $branch_id
     * @param string|null $nature
     * @return array|null
     */
    public function get_ledger_by_name($name, $branch_id, $nature = null)
    {
        $this->db->select('account_ledgers.*');
        $this->db->from('account_ledgers');
        $this->db->where('account_ledgers.branch_id', $branch_id);
        $this->db->where('LOWER(account_ledgers.name)', strtolower($name));
        
        if ($nature) {
            $this->db->join('account_groups', 'account_ledgers.group_id = account_groups.id');
            $this->db->where('account_groups.nature', $nature);
        }
        
        return $this->db->get()->row_array();
    }

    /**
     * Get fee ledgers (income)
     */
    public function get_fee_ledgers($branch_id)
    {
        $this->db->select('account_ledgers.*');
        $this->db->from('account_ledgers');
        $this->db->join('account_groups', 'account_ledgers.group_id = account_groups.id');
        $this->db->where('account_groups.nature', 'income');
        $this->db->where('account_ledgers.branch_id', $branch_id);
        return $this->db->get()->result_array();
    }
}
