<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class GalleryModel extends CI_Model
{
   public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function fetchgallerycategory($table,$branchID,$offset,$perPage)
    {
        $this->db->select('*');
        $this->db->from ($table);
        $this->db->where('fk_branchID',$branchID);
        $this->db->limit($perPage, $offset);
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
    public function getTotalRows($table)
    {
        return $this->db->count_all($table);$this->db->where('class_id', $classID);
        $this->db->where('section_id', $sectionID);
    }
    public function fetchgallery($table,$branchID,$categoryID,$offset,$perPage)
    {
        $this->db->select('*');
        $this->db->from ($table);
        $this->db->where('fk_branchID',$branchID);
        $this->db->where('gal_cat_id',$categoryID);
        $this->db->limit($perPage, $offset);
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
}
?>
