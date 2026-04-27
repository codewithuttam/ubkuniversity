<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class FeesReportsModel extends CI_Model
{
   public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }
    public function monthlyFeesCollectionAmount($branchID)
    {
        $this->db->select('DATE_FORMAT(fee_receipt.receipt_date, "%Y-%m") AS month, SUM(fee_receipt.receipt_amount) AS total_fees_collected');
        $this->db->from('fee_receipt');
        $this->db->where('fee_receipt.fk_branchID',$branchID);
        $this->db->where('fee_receipt.receipt_date >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)');
        $this->db->where('fee_receipt.receipt_date < CURDATE()');
        $this->db->group_by('month');
        $this->db->order_by('month');
        $query=$this->db->get();
        return $query->result_array();
    }
}

