<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class AdmissionReport_model extends CI_Model
{
    function __construct()
    {
		$this->load->database();
        parent::__construct();
    }


    public function AdmissionReports($branchID,$dateRange,$academy_session_id,$class,$section,$student_id)
    {
		$start_date =$dateRange[0];
		$end_date =$dateRange[1];
		 $this->db->distinct(); 
		$this->db->select('(SELECT  course_fees- (SELECT sum( emi.amount) FROM  emi 
        WHERE `fk_student_id` = students.id AND `status` = "paid") as total
		FROM admission_details 
        WHERE admission_details.student_id  =  students.id) as balnce_amount,admission_details.course_fees as total_fees, (SELECT sum( emi.amount) FROM  emi 
        WHERE `fk_student_id` = students.id AND `status` = "paid" ) as paid_amount, students.id as student_id,students.roll_no ,students.Profile_status,CONCAT(students.firstname," ", students.lastname) AS full_name,students.admission_no,students.admission_date,students.ec_no,classes.class,sections.section');
		$this->db->join('student_session', 'student_session.student_id = students.id');
		$this->db->join('classes', 'classes.id = student_session.class_id');
		$this->db->join('sections', 'sections.id = student_session.section_id');
		$this->db->join('admission_details', 'admission_details.student_id = students.id','left');
		$this->db->join('emi', 'emi.fk_student_id = students.id');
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
		$this->db->where("DATE(students.admission_date) BETWEEN '$start_date' AND '$end_date'" );
		$this->db->where("students.created_by" , $branchID);
		$this->db->from('students');
		$this->db->group_by('admission_details.id');
		$this->db->group_by('students.id');
		$query=$this->db->get();
		// echo $this->db->last_query();exit;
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
		
		if($batch!='')
		{
			$this->db->where('student_session.fk_batch_id',$batch);	
		}	
		
		$this->db->where("students.created_by" , $branchID);
		$this->db->where("DATE(students.admission_date) BETWEEN '$start_date' AND '$end_date'" );
		$this->db->from('students');
	    $this->db->group_by('students.id');
		$query=$this->db->get();
		//echo $this->db->last_query();exit;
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
?>
