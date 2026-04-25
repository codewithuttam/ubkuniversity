<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class BatchModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function fetchbatchbyClass($classID,$branchID)
    {
        $this->db->distinct();
        $this->db->select('batch.*,batch.id as value,batch.batch_name as label ,batch_subjects.class_id');
        $this->db->from('batch');
        $this->db->join('batch_subjects', 'batch_subjects.fk_batch_id = batch.id','left');
        $this->db->where('batch.fk_branchId', $branchID);
        $this->db->where('batch_subjects.class_id', $classID);
        $this->db->group_by('batch.batch_name');
        $query = $this->db->get();
        $result = $query->num_rows();
        
        if($result>0){
        return $query->result_array();
        }else{
        return false;
        }
    }
}

