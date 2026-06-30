<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class HomeworkModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function fetchhomeworklist($studentID,$offset,$perPage,$active_session)
    {
        $this->db->select('id,class_id,section_id');
        $this->db->from ('student_session');
        $this->db->where('student_id',$studentID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            $row = $query->row_array();
            $classID = $row['class_id'];
            $sectionID = $row['section_id'];
            $this->db->select('homework.*,subjects.name,homework_evaluation.status,homework_evaluation.date');
            $this->db->from('homework');
            $this->db->where('homework.class_id', $classID);
            $this->db->where('homework.section_id', $sectionID);
            $this->db->where('homework.session_id', $active_session);
            $this->db->where('homework.status','publish');
            $this->db->join('subjects', 'subjects.id = homework.subject_id');
            $this->db->join('homework_evaluation', 'homework_evaluation.homework_id = homework.id AND homework_evaluation.student_id = ' . $studentID, 'left');
            $this->db->limit($perPage, $offset);
            $this->db->order_by('homework.id', 'desc');
            $query = $this->db->get();
            return $query->result_array();
        }
        else{
            return false ;
        }
    }
    public function getTotalRows($table,$branchID,$studentID,$active_session)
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
            $sectionID = $row['section_id'];
            $this->db->where('created_by', $branchID);
            $this->db->where('class_id', $classID);
            $this->db->where('section_id', $sectionID);
            $this->db->where('session_id', $active_session);
            $this->db->where('status','publish');
            $this->db->from ($table);
            $query = $this->db->get();
            $result = $query->num_rows();
            return $result;
        }
        else{ 
            return false ;
        }
    }

    public function fetchhomeworktablecountforstaff($staffID, $branchID, $class_id = null, $section_id = null, $subject_id = null, $perPage = null, $offset = null , $active_session = null)
    {
        $this->db->select('homework.*, COUNT(homework_evaluation.id) as total_submission,CONCAT(staff.name," ",staff.surname) AS staff_name,sections.section,subjects.name as subject,classes.class');
        $this->db->from('homework');
        $this->db->where('homework.created_by', $branchID);
           $this->db->where('homework.session_id', $active_session);
        $this->db->join('homework_evaluation', 'homework_evaluation.homework_id = homework.id', 'left');
        $this->db->join('staff', 'staff.id = homework.staff_id','left');
        $this->db->join('classes', 'classes.id = homework.class_id','left');
        $this->db->join('sections', 'sections.id = homework.section_id','left');
        $this->db->join('subjects', 'subjects.id = homework.subject_id','left');


        if ($staffID != null) {
            $this->db->where('homework.staff_id', $staffID);
        }
        if ($class_id != null) {
            $this->db->where('homework.class_id', $class_id);
        }
        if ($section_id != null) {
            $this->db->where('homework.section_id', $section_id);
        }
        if ($subject_id != null) {
            $this->db->where('homework.subject_id', $subject_id);
        }

        $this->db->group_by('homework.id');
        $this->db->order_by('homework.id', 'desc');

        if ($perPage != null || $offset != null) {
            $this->db->limit($perPage, $offset);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                return $query->result_array();
            } else {
                return false;
            }
        } else {
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                return $result;
            } else {
                return false;
            }
        }
    }
    public function fetchhomeworktablecountforstaffrow($staffID, $branchID, $class_id, $section_id, $subject_id,$active_session = null)
    {
        $this->db->select('homework.*, COUNT(homework_evaluation.id) as total_submission,CONCAT(staff.name," ",staff.surname) AS staff_name,sections.section,subjects.name as subject,classes.class');
        $this->db->from('homework');
        $this->db->where('homework.created_by', $branchID);
        $this->db->where('homework.session_id', $active_session);
        $this->db->join('homework_evaluation', 'homework_evaluation.homework_id = homework.id', 'left');
        $this->db->join('staff', 'staff.id = homework.staff_id','left');
        $this->db->join('classes', 'classes.id = homework.class_id','left');
        $this->db->join('sections', 'sections.id = homework.section_id','left');
        $this->db->join('subjects', 'subjects.id = homework.subject_id','left');


        if ($staffID != null) {
            $this->db->where('homework.staff_id', $staffID);
        }
        if ($class_id != null) {
            $this->db->where('homework.class_id', $class_id);
        }
        if ($section_id != null) {
            $this->db->where('homework.section_id', $section_id);
        }
        if ($subject_id != null) {
            $this->db->where('homework.subject_id', $subject_id);
        }
        $this->db->group_by('homework.id');
        $this->db->order_by('homework.id', 'desc');
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                return $result;
            } else {
                return false;
            }
        }
    
    public function gethomeworklistByClassSectionBranchRow($staffID, $branchID, $class_id = null, $section_id = null, $subject_id = null,$date=Null)
    {
        $this->db->select('homework.*, COUNT(homework_evaluation.id) as total_submission,CONCAT(staff.name," ",staff.surname) AS staff_name,sections.section,subjects.name as subject,classes.class');
        $this->db->from('homework');
        $this->db->where('homework.created_by', $branchID);
        $this->db->join('homework_evaluation', 'homework_evaluation.homework_id = homework.id', 'left');
        $this->db->join('staff', 'staff.id = homework.staff_id','left');
        $this->db->join('classes', 'classes.id = homework.class_id','left');
        $this->db->join('sections', 'sections.id = homework.section_id','left');
        $this->db->join('subjects', 'subjects.id = homework.subject_id','left');


        if ($staffID != null) {
            $this->db->where('homework.staff_id', $staffID);
        }
        if ($class_id != null) {
            $this->db->where('homework.class_id', $class_id);
        }
        if ($section_id != null) {
            $this->db->where('homework.section_id', $section_id);
        }
        if ($subject_id != null) {
            $this->db->where('homework.subject_id', $subject_id);
        }
        if ($date != null) {
            $this->db->where('homework.homework_date', $date);
        }
        $this->db->group_by('homework.id');
        $this->db->order_by('homework.id', 'desc');
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                return $result;
            } else {
                return false;
            }
        
    }
    public function gethomeworklistByClassSectionBranch($staffID, $branchID, $class_id = null, $section_id = null, $subject_id = null,$perPage =null,$offset=null,$date=null)
    {
        $this->db->select('homework.*, COUNT(homework_evaluation.id) as total_submission,CONCAT(staff.name," ",staff.surname) AS staff_name,sections.section,subjects.name as subject,classes.class');
        $this->db->from('homework');
        $this->db->where('homework.created_by', $branchID);
        $this->db->join('homework_evaluation', 'homework_evaluation.homework_id = homework.id', 'left');
        $this->db->join('staff', 'staff.id = homework.staff_id','left');
        $this->db->join('classes', 'classes.id = homework.class_id','left');
        $this->db->join('sections', 'sections.id = homework.section_id','left');
        $this->db->join('subjects', 'subjects.id = homework.subject_id','left');


        if ($staffID != null) {
            $this->db->where('homework.staff_id', $staffID);
        }
        if ($class_id != null) {
            $this->db->where('homework.class_id', $class_id);
        }
        if ($section_id != null) {
            $this->db->where('homework.section_id', $section_id);
        }
        if ($subject_id != null) {
            $this->db->where('homework.subject_id', $subject_id);
        }
        if ($date != null) {
            $this->db->where('homework.homework_date', $date);
        }
        $this->db->group_by('homework.id');
        $this->db->order_by('homework.id', 'desc');
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }


    public function getHomeworkwithSubmissionCount($branchID,$class_id,$section_id,$subject_id,$perPage = null,$offset = null)
    {
        $this->db->select('*');
        $this->db->from ('homework');
        $this->db->where('homework.created_by',$branchID);
        $this->db->join('homework_evaluation', 'homework_evaluation.homework_id = homework.id AND homework_evaluation.status = submitted' , 'left');
        if($class_id != null){
            $this->db->where('homework.class_id',$class_id);
        }
        if($section_id != null){
            $this->db->where('homework.section_id',$section_id);
        }
        if($subject_id != null){
            $this->db->where('homework.subject_id',$subject_id);
        }
        if($perPage != null || $offset != null){
            $this->db->limit($perPage, $offset);
            $this->db->order_by("id","desc");
            $query = $this->db->get();
            $result = $query->num_rows();
            if($result>0)
            {
                return $query->result_array();
            }
            else{ 
                return false ;
            }
        }else{
            $query = $this->db->get();
            $result = $query->num_rows();
            if($result>0)
            {
                return $result;
            }
            else{ 
                return false ;
            }
        }
    }

    public function getStudentlistWhosubmitted($id)
    {
        $this->db->select('homework_evaluation.id,homework_evaluation.number,homework_evaluation.remark,homework_evaluation.date,homework_evaluation.status,students.roll_no,students.id as student_id, CONCAT(students.firstname, " ", students.lastname) as full_name,classes.class,sections.section');
        $this->db->from('homework_evaluation');
        $this->db->join('students', 'students.id = homework_evaluation.student_id');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id','left');
        $this->db->join('sections', 'sections.id = student_session.section_id','left');        
        $this->db->where('homework_evaluation.homework_id', $id);
        $query = $this->db->get();
        $result = $query->num_rows();
        return $query->result_array();
        
    }

    public function getStudentlistWhosubmittedwithhomeworkTitle($id)
    {
        $this->db->select('homework.title,homework_evaluation.id,homework_evaluation.number,homework_evaluation.remark,homework_evaluation.date,homework_evaluation.status,students.roll_no,students.id as student_id, CONCAT(students.firstname, " ", students.lastname) as full_name,classes.class,sections.section');
        $this->db->from('homework_evaluation');
        $this->db->join('homework', 'homework.id = homework_evaluation.homework_id');
        $this->db->join('students', 'students.id = homework_evaluation.student_id');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id','left');
        $this->db->join('sections', 'sections.id = student_session.section_id','left');
        $this->db->where('homework_evaluation.homework_id', $id);
        $query = $this->db->get();
        $query->num_rows();
        return $query->result_array();
        
    }

    public function getStudenthomeworklistWhosubmitted($id)
    {
        $this->db->select('*');
        $this->db->from('submitted_homework');    
        $this->db->where('submitted_homework.homework_evaluation_id', $id);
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

    public function fetchnoteablecountforstaff($staffID, $branchID, $class_id = null, $section_id = null, $subject_id = null, $perPage = null, $offset = null, $active_session = null)
    {
        $this->db->select('notes.*,CONCAT(staff.name," ",staff.surname) AS staff_name,sections.section,subjects.name as subject,classes.class');
        $this->db->from('notes');
        $this->db->where('notes.fk_branchID', $branchID);
        $this->db->where('notes.session_id', $active_session);
        $this->db->join('staff', 'staff.id = notes.fk_staffID','left');
        $this->db->join('classes', 'classes.id = notes.class_id','left');
        $this->db->join('sections', 'sections.id = notes.section_id','left');
        $this->db->join('subjects', 'subjects.id = notes.sub_id','left');


        if ($staffID != null) {
            $this->db->where('notes.fk_staffID', $staffID);
        }
        if ($class_id != null) {
            $this->db->where('notes.class_id', $class_id);
        }
        if ($section_id != null) {
            $this->db->where('notes.section_id', $section_id);
        }
        if ($subject_id != null) {
            $this->db->where('notes.sub_id', $subject_id);
        }

        $this->db->group_by('notes.id');
        $this->db->order_by('notes.id', 'desc');

        if ($perPage != null || $offset != null) {
            $this->db->limit($perPage, $offset);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                return $query->result_array();
            } else {
                return false;
            }
        } else {
            $query = $this->db->get();
            //echo $this->db->last_query(); exit;
            $result = $query->num_rows();
            if ($result > 0) {
                return $result;
            } else {
                return false;
            }
        }
    }
    public function fetchnoteRows($staffID, $branchID, $class_id=null, $section_id=null,$subject_id=null,$active_session=null)
    {
           
        $this->db->select('notes.*,CONCAT(staff.name," ",staff.surname) AS staff_name,sections.section,subjects.name as subject,classes.class');
        $this->db->from('notes');
        $this->db->where('notes.fk_branchID', $branchID);
        $this->db->where('notes.session_id', $active_session);
        $this->db->join('staff', 'staff.id = notes.fk_staffID','left');
        $this->db->join('classes', 'classes.id = notes.class_id','left');
        $this->db->join('sections', 'sections.id = notes.section_id','left');
        $this->db->join('subjects', 'subjects.id = notes.sub_id','left');


        if ($staffID != null) {
            $this->db->where('notes.fk_staffID', $staffID);
        }
        if ($class_id != null) {
            $this->db->where('notes.class_id', $class_id);
        }
        if ($section_id != null) {
            $this->db->where('notes.section_id', $section_id);
        }
        if ($subject_id != null) {
            $this->db->where('notes.sub_id', $subject_id);
        }

        $this->db->group_by('notes.id');
        $this->db->order_by('notes.id', 'desc');

             $query = $this->db->get();
        

            $result = $query->num_rows();
            if ($result > 0) {
                return $result;
            } else {
                return false;
            }
        
    }

    public function gethomeworkdetails($homeworkID)
    {
        $this->db->select('homework.*,CONCAT(staff.name," ",staff.surname) as staff_name,staff.device_token');
        $this->db->from('homework');
        $this->db->join('staff', 'staff.id = homework.staff_id','left');    
        $this->db->where('homework.id', $homeworkID);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getstudentDetails($studentID)
    {
        $this->db->select('CONCAT(students.firstname," ",students.lastname) as student_name');
        $this->db->from('students');
        $this->db->join('staff', 'staff.id = homework.staff_id','left');    
        $this->db->where('students.id', $studentID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $result;
        } else {
            return array();
        }
    }

    public function gethomeworkFullDetails($id,$studentID)
    {
        $this->db->select('submitted_homework.file');
        $this->db->from('submitted_homework');
        $this->db->join('homework_evaluation', 'homework_evaluation.id = submitted_homework.homework_evaluation_id');    
        $this->db->where('homework_evaluation.homework_id', $id);
        $this->db->where('homework_evaluation.student_id', $studentID);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getHomeWorkCount($branchID,$month,$year,$staffID)
    {
        $years_months=$year.'-'.$month;
        $this->db->select('count(*) as class_count, class_id,classes.class as class_name,homework.section_id, sections.section');
        $this->db->from('homework');
        $this->db->join('classes', 'classes.id = homework.class_id');    
        $this->db->join('sections', 'sections.id = homework.section_id');    
        $this->db->where('homework.created_by', $branchID);
        $this->db->where("DATE_FORMAT(create_date,'%Y-%m')", $years_months);
        $this->db->where('homework.staff_id', $staffID);
        $this->db->group_by('class_id');
        $this->db->group_by('section_id');
        $query = $this->db->get();
        return $query->result_array();

    }
    public function getHomeWorkCountDaily($branchID,$homeworkdate,$staffID)
    {
        $this->db->select('count(*) as class_count, class_id,classes.class as class_name,homework.section_id, sections.section');
        $this->db->from('homework');
        $this->db->join('classes', 'classes.id = homework.class_id');    
        $this->db->join('sections', 'sections.id = homework.section_id');    
        $this->db->where('homework.created_by', $branchID);
        $this->db->where("create_date", $homeworkdate);
        $this->db->where('homework.staff_id', $staffID);
        $this->db->group_by('class_id');
        $this->db->group_by('section_id');
        $query = $this->db->get();
       //echo $this->db->last_query(); exit;
        return $query->result_array();
    }
    public function homeworklistmontly($branchID,$class_id,$session_id,$staffID,$years_month)
    {
        $this->db->select('*');
        $this->db->from('homework');
        $this->db->join('classes', 'classes.id = homework.class_id');    
        $this->db->join('sections', 'sections.id = homework.section_id');    
        $this->db->where('homework.created_by', $branchID);
        $this->db->where('homework.class_id', $class_id);
        $this->db->where('homework.section_id', $session_id);
        $this->db->where("DATE_FORMAT(create_date,'%Y-%m')", $years_month);
        $this->db->where('homework.staff_id', $staffID);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function homeworklistDaily($branchID,$class_id,$session_id,$staffID,$homeworkdate)
    {
        $this->db->select('*');
        $this->db->from('homework');
        $this->db->join('classes', 'classes.id = homework.class_id');    
        $this->db->join('sections', 'sections.id = homework.section_id');    
        $this->db->where('homework.created_by', $branchID);
        $this->db->where('homework.class_id', $class_id);
        $this->db->where('homework.section_id', $session_id);
        $this->db->where("create_date", $homeworkdate);
        $this->db->where('homework.staff_id', $staffID);
        $query = $this->db->get();
        return $query->result_array();
    }
}

?>
