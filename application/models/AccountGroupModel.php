<?php
defined('BASEPATH') or exit('No direct script access allowed');

class AccountGroupModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    // =========================
    // ACCOUNT GROUPS
    // =========================
    public function get_account_groups($branch_id = null, $paginate = true, $per_page = 10, $offset = 0)
    {
        $this->db->select('g.*, pg.name as parent_name');
        $this->db->from('account_groups g');
        $this->db->join('account_groups pg', 'g.parent_id = pg.id', 'left');
        $this->db->order_by('g.id', 'asc');
        if ($paginate) {
            $this->db->limit($per_page, $offset);
        }
        return $this->db->get()->result_array();
    }

    public function get_account_group_by_id($id)
    {
        return $this->db->get_where('account_groups', ['id' => $id])->row_array();
    }

    public function insert_account_group($data)
    {
        $this->db->insert('account_groups', $data);
        return $this->db->insert_id();
    }

    public function update_account_group($id, $data)
    {
        $this->db->where('id', $id);
        return $this->db->update('account_groups', $data);
    }

    public function delete_account_group($id)
    {
        // Prevent deleting system groups
        $group = $this->get_account_group_by_id($id);
        if ($group['is_system']) {
            return false;
        }
        $this->db->where('id', $id);
        return $this->db->delete('account_groups');
    }

    // =========================
    // PAYMENT MODES
    // =========================
    public function get_payment_modes($active_only = true)
    {
        $this->db->from('payment_modes');
        if ($active_only) {
            $this->db->where('status', 'active');
        }
        $this->db->order_by('id', 'asc');
        return $this->db->get()->result_array();
    }

    public function get_payment_mode_by_id($id)
    {
        return $this->db->get_where('payment_modes', ['id' => $id])->row_array();
    }

    public function insert_payment_mode($data)
    {
        $this->db->insert('payment_modes', $data);
        return $this->db->insert_id();
    }

    public function update_payment_mode($id, $data)
    {
        $this->db->where('id', $id);
        return $this->db->update('payment_modes', $data);
    }

    public function delete_payment_mode($id)
    {
        $this->db->where('id', $id);
        return $this->db->delete('payment_modes');
    }

    // =========================
    // ACCOUNT LEDGERS
    // =========================
    public function get_account_ledgers($branch_id = 1, $paginate = true, $per_page = 10, $offset = 0, $filters = [])
    {
        $this->db->select('al.*, ag.name as group_name, ag.nature as group_nature');
        $this->db->from('account_ledgers al');
        $this->db->join('account_groups ag', 'al.group_id = ag.id');
        if (isset($filters['group_id'])) {
            $this->db->where('al.group_id', $filters['group_id']);
        }
        if (isset($filters['nature'])) {
            $this->db->where('ag.nature', $filters['nature']);
        }
        if (isset($filters['status'])) {
            $this->db->where('al.status', $filters['status']);
        }
        $this->db->order_by('al.id', 'desc');
        if ($paginate) {
            $this->db->limit($per_page, $offset);
        }
        return $this->db->get()->result_array();
    }

    public function get_account_ledger_by_id($id, $branch_id = null)
    {
        $this->db->select('al.*, ag.name as group_name, ag.nature as group_nature');
        $this->db->from('account_ledgers al');
        $this->db->join('account_groups ag', 'al.group_id = ag.id');
        $this->db->where('al.id', $id);
        return $this->db->get()->row_array();
    }

    public function insert_account_ledger($data)
    {
        $this->db->insert('account_ledgers', $data);
        return $this->db->insert_id();
    }

    public function update_account_ledger($id, $data)
    {
        $this->db->where('id', $id);
        return $this->db->update('account_ledgers', $data);
    }

    public function delete_account_ledger($id)
    {
        // Prevent deleting system ledgers
        $ledger = $this->get_account_ledger_by_id($id);
        if ($ledger['is_system']) {
            return false;
        }
        $this->db->where('id', $id);
        return $this->db->delete('account_ledgers');
    }

    // =========================
    // UTILITY: TOTAL COUNT
    // =========================
    public function get_total_rows($table)
    {
        return $this->db->count_all_results($table);
    }
}
