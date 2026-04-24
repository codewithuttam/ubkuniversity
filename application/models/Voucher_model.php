<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class Voucher_model extends CI_Model
{
    function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function vouchers($company_id, $offset, $perPage)
    {
        $this->db->select('vouchers.*,voucher_type.name as voucher_type_name');
        $this->db->from('vouchers');
        $this->db->join('voucher_type', 'voucher_type.id = vouchers.fk_voucherType_id');
        $this->db->where('vouchers.fk_companyID', $company_id);
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        //echo $this->
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    

}
