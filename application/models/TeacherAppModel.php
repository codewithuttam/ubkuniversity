<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class TeacherAppModel extends CI_Model
{
   public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function Staff_details_update($table,$array,$condition) 
    {
    $this->db->set($array);
    $this->db->where($condition);
    $this->db->update($table);
    return TRUE;
    }
    public function Staff_details_update1($table,$array,$condition) 
    {
    $this->db->set($array);
    $this->db->where($condition);
    $this->db->update($table);

    $this->db->where($condition);
    $query = $this->db->get($table);
    return $query->row();
    }
    
    public function fetchleaverequest($staff_id)
    {
        $this->db->select("*");
        $this->db->from('staff_leave_request');
        $this->db->where('staff_leave_request.staff_id', $staff_id);
        $this->db->join('leave_types', 'leave_types.id = staff_leave_request.leave_type_id');
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getTotalRows($table)
    {
        return $this->db->count_all($table);
    }
    public function fetchalltableforAPP($table, $offset, $perPage,$staffID)
    {
        $this->db->where($table.'.staff_id', $staffID);
        $this->db->join('leave_types', 'leave_types.id = '.$table.'.leave_type_id');
        $query = $this->db->get($table, $perPage, $offset);
        
        if ($query->num_rows() > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function fetchsubject($sectionID,$class_id,$staff_id){
        $this->db->select('*');
        $this->db->from('teacher_subjects');
        $this->db->where('teacher_subjects.teacher_id', $staff_id);
        $this->db->join('class_sections', 'class_sections.id = teacher_subjects.class_section_id');
        $this->db->join('subjects', 'subjects.id = teacher_subjects.subject_id');
        $this->db->where('class_sections.class_id', $class_id);
        $this->db->where('class_sections.section_id', $sectionID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result > 0){
            return $query->result_array();
        }else
        {
           return false;
        }
    }

    
    public function fetchclassList($table,$admin_id)
    {
        $this->db->select('*');
        $this->db->from($table);
        $this->db->where('fk_adminid', $admin_id);
        $this->db->order_by('id', 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result > 0){
            return $query->result_array();
        }else
        {
           return false;
        }
    }
    public function searchsectionoftheClass($class_id,$id)
    {
        $this->db->select('*');
        $this->db->from('class_sections');
        $this->db->where('class_sections.class_id', $class_id);
        $this->db->join('sections', 'sections.id = class_sections.section_id');
        $this->db->where('sections.fk_adminid', $id);

        $query=$this->db->get();
        $result=$query->num_rows();
        if($result > 0){  
            return $query->result_array();
        }else
        {
            return false;
        }
    }
    

}
?>
