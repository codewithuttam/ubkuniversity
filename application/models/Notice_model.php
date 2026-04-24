<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class Notice_model extends CI_Model
{
    function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function fetchnoticelist($table,$branchID,$offset,$perPage,$studentID)
    {
        $this->db->select('*');
        $this->db->from ('student_session');
        $this->db->where('student_id',$studentID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            $row = $query->row_array();
            $classID = $row['class_id'];
            $section_id = $row['section_id'];
            $this->db->select('*');
            $this->db->from ($table);
            $this->db->where('fk_branchID',$branchID);
            $this->db->where('class_id', $classID);
            $this->db->where('section_id', $section_id);
            $this->db->limit($perPage,$offset);
            $query = $this->db->get();
            $result = $query->num_rows();
            if($result>0)
            {
                return $query->result_array();
            }
            else{ 
                return false ;
            }
        }
        else{
            return false;
        }
    }

    public function getTotalRows($table,$branchID,$studentID)
    {
        $this->db->select('*');
        $this->db->from ('student_session');
        $this->db->where('student_id',$studentID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            $row = $query->row_array();
            $classID = $row['class_id'];
            $section_id = $row['section_id'];
            $this->db->where('fk_branchID', $branchID);
            $this->db->where('class_id', $classID);
            $this->db->where('section_id', $section_id);
            $this->db->from ($table);
            $query = $this->db->get();
            $result = $query->num_rows();
            return $result;

        }
        else{
            return false;
        }
    }
}
?>
