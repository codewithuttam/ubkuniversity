<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Expense_model extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function get_expenses($branch_id, $limit = 10, $offset = 0)
    {
        $this->db->select('expenses.*, l1.name as expense_ledger_name, l2.name as payment_ledger_name, account_vouchers.voucher_no');
        $this->db->from('expenses');
        $this->db->join('account_ledgers l1', 'l1.id = expenses.ledger_id');
        $this->db->join('account_ledgers l2', 'l2.id = expenses.payment_ledger_id');
        $this->db->join('account_vouchers', 'account_vouchers.id = expenses.voucher_id', 'left');
        $this->db->where('expenses.branch_id', $branch_id);
        $this->db->order_by('expenses.expense_date', 'DESC');
        $this->db->limit($limit, $offset);
        return $this->db->get()->result_array();
    }

    public function get_expense_by_id($id, $branch_id)
    {
        $this->db->select('expenses.*, l1.name as expense_ledger_name, l2.name as payment_ledger_name, account_vouchers.voucher_no');
        $this->db->from('expenses');
        $this->db->join('account_ledgers l1', 'l1.id = expenses.ledger_id');
        $this->db->join('account_ledgers l2', 'l2.id = expenses.payment_ledger_id');
        $this->db->join('account_vouchers', 'account_vouchers.id = expenses.voucher_id', 'left');
        $this->db->where('expenses.id', $id);
        $this->db->where('expenses.branch_id', $branch_id);
        return $this->db->get()->row_array();
    }

    public function insert_expense($data)
    {
        $this->db->insert('expenses', $data);
        return $this->db->insert_id();
    }

    public function update_expense($id, $data)
    {
        $this->db->where('id', $id);
        return $this->db->update('expenses', $data);
    }

    public function delete_expense($id)
    {
        $this->db->where('id', $id);
        return $this->db->delete('expenses');
    }

    public function get_expense_ledgers($branch_id)
    {
        $this->db->select('account_ledgers.id, account_ledgers.name');
        $this->db->from('account_ledgers');
        $this->db->join('account_groups', 'account_groups.id = account_ledgers.group_id');
        $this->db->where('account_groups.nature', 'expense');
        $this->db->where('account_ledgers.branch_id', $branch_id);
        return $this->db->get()->result_array();
    }

    public function get_payment_ledgers($branch_id)
    {
        $this->db->select('account_ledgers.id, account_ledgers.name');
        $this->db->from('account_ledgers');
        $this->db->join('account_groups', 'account_groups.id = account_ledgers.group_id');
        $this->db->group_start();
        $this->db->where('account_groups.system_name', 'cash_in_hand');
        $this->db->or_where('account_groups.system_name', 'bank_accounts');
        $this->db->group_end();
        $this->db->where('account_ledgers.branch_id', $branch_id);
        return $this->db->get()->result_array();
    }

    public function get_total_rows($branch_id)
    {
        $this->db->where('branch_id', $branch_id);
        return $this->db->count_all_results('expenses');
    }
}
