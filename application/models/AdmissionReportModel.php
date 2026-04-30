<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class AdmissionReportModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }


    public function AdmissionReports($branchID,$dateRange,$academy_session_id,$class,$section,$student_id)
    {
         $branchID = (int)$branchID;
         $academy_session_id = (int)$academy_session_id;
         $start_date =$dateRange[0];
         $end_date =$dateRange[1];
         $this->db->distinct();
         $this->db->select('students.id as student_id,students.roll_no,CONCAT(students.firstname," ", students.lastname) AS full_name,students.admission_no,students.admission_date,students.ec_no,classes.class,sections.section,admission_details.course_fees as total_fees');
         $this->db->select('GREATEST(IFnull(admission_details.discount, 0), IFnull((SELECT MAX(fr_disc.fees_discount) FROM fee_receipt fr_disc WHERE fr_disc.addmission_id = admission_details.id AND fr_disc.fk_branchID = ' . $branchID . ' AND fr_disc.academy_session_id = ' . $academy_session_id . ' AND fr_disc.receipt_type = "Course_fees"), 0)) as discount', false);
         $this->db->select('IFnull((SELECT SUM(fr.receipt_amount) FROM fee_receipt fr WHERE fr.addmission_id = admission_details.id AND fr.fk_branchID = ' . $branchID . ' AND fr.academy_session_id = ' . $academy_session_id . ' AND fr.receipt_type = "Course_fees"), 0) as paid_amount', false);
         $this->db->select('IFnull((SELECT fr2.due_amount FROM fee_receipt fr2 WHERE fr2.addmission_id = admission_details.id AND fr2.fk_branchID = ' . $branchID . ' AND fr2.academy_session_id = ' . $academy_session_id . ' AND fr2.receipt_type = "Course_fees" ORDER BY fr2.id DESC LIMIT 1), admission_details.due_amount) as balnce_amount', false);
         $this->db->select('(SELECT GROUP_CONCAT(CONCAT(fees_info, " : ", amount) SEPARATOR ", ") FROM admission_fees_details WHERE fk_admission_details_id = admission_details.id) as fees_breakdown');
         $this->db->from('admission_details');
         $this->db->join('students', 'students.id = admission_details.student_id');
         $this->db->join('student_session', 'student_session.student_id = students.id');
         $this->db->join('fee_receipt', 'fee_receipt.addmission_id = admission_details.id AND fee_receipt.fk_branchID = ' . $branchID . ' AND fee_receipt.academy_session_id = ' . $academy_session_id . ' AND fee_receipt.receipt_type = "Course_fees"');
         $this->db->join('classes', 'classes.id = student_session.class_id');
         $this->db->join('sections', 'sections.id = student_session.section_id');
         $this->db->where('student_session.session_id',$academy_session_id);
         if($class!=''){
            $this->db->where('student_session.class_id',$class);
        }
        if($section!='')
        {
            $this->db->where('student_session.section_id',$section);
        }
        if($student_id!='')
        {
            $this->db->where('students.id',$student_id);
        }
         $this->db->where("students.created_by" , $branchID);
         $this->db->where("DATE(students.admission_date) BETWEEN '$start_date' AND '$end_date'" );
         $query=$this->db->get();
         $result = $query->num_rows();
         if($result>0)
         {
             return $query->result_array();
        }
         else{
            return false ;
         }
    }
   
    public function medicalReport($branchID,$dateRange,$academy_session_id,$class,$section,$student_id)
    {
        $start_date =$dateRange[0];
        $end_date =$dateRange[1];
        $this->db->select('CONCAT(students.firstname," ", students.lastname) as name,students.father_name,students.roll_no,students.roll_no,student_health_report.medicine,student_health_report.date_time,student_health_report.notes,classes.class,sections.section');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->join('student_health_report', 'student_health_report.fk_student_id = student_session.student_id');
        if($class!=''){
            $this->db->where('student_session.class_id',$class);
        }
        if($section!='')
        {
            $this->db->where('student_session.section_id',$section);
        }
        if($student_id!='')
        {
            $this->db->where('students.id',$student_id);
        }
        $this->db->where('student_session.session_id',$academy_session_id);
        $this->db->where("DATE(student_health_report.date_time) BETWEEN '$start_date' AND '$end_date'" );
        $this->db->where("students.created_by" , $branchID);
        $this->db->from('students');
        $query=$this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return $query->result_array();
        }
        else{
            return false ;
        }
    }
    public function AdmissionCountReports($branchID,$duration,$academy_session_id,$class,$section,$batch)
    {
        $start_date =$duration[0];
        $end_date =$duration[1];
        $this->db->select('sum(admission_details.course_fees) as total_course_amount');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->join('admission_details', 'admission_details.student_id = students.id');
        $this->db->join('emi', 'emi.fk_student_id = students.id');
        if($class!=''){
            $this->db->where('student_session.class_id',$class);
        }
        if($section!='')
        {
            $this->db->where('student_session.section_id',$section);    
        }
        $this->db->where('student_session.session_id',$academy_session_id);
        $this->db->where("students.created_by" , $branchID);
        $this->db->where("DATE(students.admission_date) BETWEEN '$start_date' AND '$end_date'" );
        $this->db->from('students');
        $this->db->group_by('students.id');
        $query=$this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return $query->result_array();
        }
        else{
            return false ;
        }

    }
    public function MonthlyAdmissionCount($branchID)
    {
        $this->db->select('DATE_FORMAT(students.admission_date, "%Y-%m") AS month, COUNT(*) AS total_admission');
        $this->db->from('students');
        $this->db->where('students.created_by',$branchID);
        $this->db->where('students.admission_date >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)');
        $this->db->where('students.admission_date < CURDATE()');
        $this->db->group_by('month');
        $this->db->order_by('month');
        $query=$this->db->get();
        return $query->result_array();
    }
}

