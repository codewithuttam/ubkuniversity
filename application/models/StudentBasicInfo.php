<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class StudentBasicInfo extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }
    public function getStudentBasicData(int $studentId,int $activeSessionId)
    {
        $this->db->select('students.id,students.firstname,students.lastname,students.email,students.roll_no,student_session.class_id,student_session.section_id');
        $this->db->from('students');
        $this->db->join('student_session', 'students.id = student_session.student_id');
        $this->db->where('student_session.session_id', $activeSessionId);
        $this->db->where('students.id', $studentId);
        $query = $this->db->get();
        return $query->row_array();
      
    }


}