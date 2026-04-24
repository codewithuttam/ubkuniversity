<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class Admin_invoice_model extends CI_Model
{
    function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function fetchPayingMonthlyPayments($adminID, $receipt_id)
    {
        $this->db->select('*');
        $this->db->from('paying_monthly_payments');
        $this->db->where('paying_monthly_payments.id', $receipt_id);
        //$this->db->where('paying_monthly_payments.fk_admin_id', $adminID);
        $query = $this->db->get();    
        //echo $this->db->last_query();exit;
        return $query->result_array();
        
    }

    public function fetchAdminTable($adminID)
    {
        
        $this->db->select('admin.*,states.name as state_name,states.state_code');
        $this->db->from('admin');
        $this->db->where('admin.id', $adminID);
        $this->db->join('states', 'states.id =admin.fk_state_id','left');
        $query = $this->db->get();
        return $query->result_array();
        
    }
    public function getbuyerDetails($branch_id)
    {
        
        $this->db->select('fee_receipt_info.*,states.name as state_name,states.state_code');
        $this->db->from('fee_receipt_info');
        $this->db->where('fee_receipt_info.fk_branchID', $branch_id);
        $this->db->join('states', 'states.id =fee_receipt_info.fk_state_id','left');
        $query = $this->db->get();
        return $query->result_array();
        
    }

    public function fetchMonthlyPaymentsInvoiceTable($receipt_id)
    {
        $this->db->select('monthly_payments_invoice.*');
        $this->db->from('monthly_payments_invoice');
        $this->db->where('monthly_payments_invoice.fk_paying_monthly_id', $receipt_id);
        $query = $this->db->get();
        return $query->result_array();    
    }
}
