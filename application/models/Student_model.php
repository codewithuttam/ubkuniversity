<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class Student_model extends CI_Model
{
    function __construct()
    {
        $this->load->database();
        parent::__construct();
    }
    public function studentsubjectlist($branchID, $studentID)
    {
        $this->db->select('*');
        $this->db->from('student_session');
        $this->db->where('student_id', $studentID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $row = $query->row_array();
            $batchID = $row['fk_batch_id'];
            $this->db->distinct();
            $this->db->select('subjects.*');
            $this->db->where('batch_subjects.fk_batch_id', $batchID);
            $this->db->from('batch_subjects');
            $this->db->join('subjects', 'subjects.id = batch_subjects.subject_id');

            $query = $this->db->get();
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getlastrollByclassSection($class_id, $section_id, $branchID)
    {
        $this->db->select('MAX(s.roll_no) as latest_roll_number', FALSE);
        $this->db->from('student_session ss');
        $this->db->join('students s', 'ss.student_id = s.id', 'left');
        $this->db->where('ss.class_id', $class_id);
        $this->db->where('ss.section_id', $section_id);
        $this->db->where('s.created_by', $branchID);
        $query = $this->db->get();
        $result = $query->row();

        $latest_roll_number = (int) $result->latest_roll_number;

        return $latest_roll_number;
    }
    public function getstudentsubjectlist($studentID)
    {
        $this->db->distinct();
        $this->db->select('subjects.*');
        $this->db->where('student_session.student_id', $studentID);
        $this->db->from('class_subjects');
        $this->db->join('subjects', 'subjects.id = class_subjects.subject_id');
        $this->db->join('student_session', 'student_session.class_id = class_subjects.class_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getStudentTeacherlist($student_id, $sessionID)
    {
        $this->db->distinct();
        $this->db->select("CONCAT(staff.name, ' ', staff.surname) as full_name, staff.id as staff_id,staff.image,staff.qualification");
        $this->db->where('student_session.student_id', $student_id);
        $this->db->where('teacher_subjects.session_id', $sessionID);
        $this->db->where('teacher_subjects.is_active', 'Yes');
        $this->db->from('teacher_subjects');
        $this->db->join('student_session', 'student_session.class_id = teacher_subjects.class_id');
        $this->db->join('staff', 'staff.id = teacher_subjects.fk_staff_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getTeachersubjects($student_id, $id)
    {
        $this->db->select("subjects.id as subject_id,subjects.name as subject");
        $this->db->where('teacher_subjects.fk_staff_id', $id);
        $this->db->where('teacher_subjects.is_active', 'Yes');
        $this->db->where('student_session.student_id', $student_id);
        $this->db->from('teacher_subjects');
        $this->db->join('subjects', 'subjects.id = teacher_subjects.subject_id');
        $this->db->join('student_session', 'student_session.class_id = teacher_subjects.class_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getstudentTotalRows($branchID, $classID = null, $sectionID = null, $keyword = null, $activeSession = NULL)
    {
        $this->db->where('created_by', $branchID);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        if ($classID !== null) {
            $this->db->where('student_session.class_id', $classID);
        }
        if ($sectionID != '' || $sectionID != null) {
            $this->db->where('student_session.section_id', $sectionID);
        }
        if ($keyword !== null) {
            $this->db->group_start();
            $this->db->like('students.admission_no', $keyword, false);
            $this->db->or_like('students.ec_no', $keyword, false);
            $this->db->or_like('students.roll_no', $keyword, false);
            $this->db->or_like('students.firstname', $keyword, false);
            $this->db->or_like('students.lastname', $keyword, false);
            $this->db->or_like('students.mobileno', $keyword, false);
            $this->db->or_like('students.gender', $keyword, false);
            $this->db->or_like('students.guardian_phone', $keyword, false);
            $this->db->or_like('students.dob', $keyword, false);
            $this->db->group_end();
        }
        if ($activeSession !== null) {
            $this->db->where('student_session.session_id', $activeSession);
        }
        $this->db->where('students.is_active', 'yes');
        $this->db->from('students');
        $query = $this->db->get();
        $result = $query->num_rows();
        return $result;
    }

    public function getstudentTotalRowsLoginCredentialList($branchID, $classID = NULL, $sectionID = NULL, $activeSession = NULL, $keyword = NULL)
    {
        $this->db->distinct();
        $this->db->select('students.id');
        $this->db->where('created_by', $branchID);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        if ($classID != '') {
            $this->db->where('student_session.class_id', $classID);
        }
        if ($sectionID != '') {
            $this->db->where('student_session.section_id', $sectionID);
        }
        if ($activeSession != '') {
            $this->db->where('student_session.session_id', $activeSession);
        }
        if ($keyword != '') {
            $this->db->group_start();
            $this->db->or_like('students.ec_no', $keyword, false);
            $this->db->or_like('students.roll_no', $keyword, false);
            $this->db->or_like('students.firstname', $keyword, false);
            $this->db->or_like('students.lastname', $keyword, false);
            $this->db->or_like('students.guardian_phone', $keyword, false);
            $this->db->group_end();
        }
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->from('students');
        $this->db->order_by('students.id', 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        return $result;
    }

    public function fetchstudenttable($branchID, $offset, $perPage, $classID = NULL, $sectionID = NULL, $keyword = NULL, $active_session = NULL)
    {
        $this->db->select('students.admission_no,students.ec_no,students.roll_no,students.firstname,students.lastname,students.id as id,classes.class,sections.section,students.father_name,students.dob,students.gender,students.mobileno,categories.category,students.steps,students.Profile_status,students.guardian_phone,student_session.current_status');
        $this->db->from('students');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.is_active', 'yes');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->join('categories', 'categories.id = students.category_id', 'left');
        if ($classID !== null || $sectionID !== null) {
            $this->db->where('student_session.class_id', $classID);
            $this->db->where('student_session.section_id', $sectionID);
        }
        if ($keyword !== null) {
            $this->db->group_start();
            $this->db->like('students.admission_no', $keyword, false);
            $this->db->or_like('students.ec_no', $keyword, false);
            $this->db->or_like('students.roll_no', $keyword, false);
            $this->db->or_like('students.firstname', $keyword, false);
            $this->db->or_like('students.lastname', $keyword, false);
            $this->db->or_like('students.mobileno', $keyword, false);
            $this->db->or_like('students.guardian_phone', $keyword, false);
            $this->db->or_like('students.father_phone', $keyword, false);
            $this->db->or_like('students.mother_phone', $keyword, false);
            $this->db->or_like('students.gender', $keyword, false);
            $this->db->or_like('students.dob', $keyword, false);
            $this->db->group_end();
        }
        $this->db->where('students.is_active', 'yes');
        $this->db->limit($perPage, $offset);
        //if ($active_session !== NULL) {
            $this->db->where('student_session.session_id', $active_session);
        //}
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function fetchstudenttableforList($branchID, $offset, $perPage, $classID = NULL, $sectionID = NULL, $keyword = NULL, $active_session = NULL)
    {
        $this->db->select('students.guardian_phone,students.guardian_name,students.admission_no,students.ec_no,students.roll_no,students.firstname,students.lastname,students.id as id,classes.class,sections.section,students.father_name,students.dob,students.gender,students.mobileno,categories.category,students.steps,students.Profile_status,student_session.current_status');
        $this->db->from('students');
        $this->db->where('students.created_by', $branchID);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->join('categories', 'categories.id = students.category_id', 'left');
        if ($classID !== null) {
            $this->db->where('student_session.class_id', $classID);
        }
        if ($sectionID != '' || $sectionID != null) {
            $this->db->where('student_session.section_id', $sectionID);
        }
        if ($keyword !== null) {
            $this->db->group_start();
            $this->db->like('students.admission_no', $keyword, false);
            $this->db->or_like('students.ec_no', $keyword, false);
            $this->db->or_like('students.roll_no', $keyword, false);
            $this->db->or_like('students.firstname', $keyword, false);
            $this->db->or_like('students.lastname', $keyword, false);
            $this->db->or_like('students.mobileno', $keyword, false);
            $this->db->or_like('students.gender', $keyword, false);
            $this->db->or_like('students.guardian_phone', $keyword, false);
            $this->db->or_like('students.father_phone', $keyword, false);
            $this->db->or_like('students.mother_phone', $keyword, false);
            $this->db->or_like('students.dob', $keyword, false);
            $this->db->group_end();
        }
        $this->db->where('student_session.session_id', $active_session);
        $this->db->where('students.is_active', 'yes');
        $this->db->limit($perPage, $offset);
        $this->db->order_by('students.firstname', 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function exportStudentdata($branchID, $section_id = '', $class_id = '')
    {
        $this->db->select('students.*,classes.class,sections.section,categories.category,courses.courses_name,courses.Courses_fees');
        $this->db->from('students');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.is_active', 'yes');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->join('admission_details', 'admission_details.student_id = students.id', 'left');
        $this->db->join('courses', 'courses.id = admission_details.course_id', 'left');
        $this->db->join('categories', 'categories.id = students.category_id', 'left');
        if ($class_id !== '' || $section_id !== '') {
            $this->db->where('student_session.class_id', $class_id);
            $this->db->where('student_session.section_id', $section_id);
        }
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function editstudent($student_data, $studentID)
    {
        $addmissionNO = $student_data['admission_no'];
        $ecNO = $student_data['ec_no'];

        $this->db->select('*');
        $this->db->from('students');
        $this->db->group_start();
        $this->db->where('admission_no', $addmissionNO);
        $this->db->or_where('ec_no', $ecNO);
        $this->db->group_end();
        $query = $this->db->get();
        $result = $query->num_rows();
        //echo $result;exit;
        if ($result == 1) {
            $ID = $query->row()->id;
            if ($ID == $studentID) {
                $this->db->where('id', $studentID);
                $this->db->update('students', $student_data);
                if ($this->db->affected_rows() > 0) {
                    return $studentID;
                } else {
                    return false;
                }
            } else {
                return false;
            }
        } else {
            $this->db->where('id', $studentID);
            $this->db->update('students', $student_data);
            return $studentID;
        }
    }


    public function studentdetailsTeacher($section_id, $class_id)
    {
        $this->db->select('*');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->where('student_session.section_id', $section_id);
        $this->db->where('student_session.class_id', $class_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function studentdata($id, $branchID, $academy_session_id)
    {
        $this->db->select('students.UDISE,students.signature,students.caste,students.aadhaar_number,students.admission_no,students.image,students.ec_no,students.roll_no,students.firstname,students.lastname,students.id as id,classes.id as class_id,sections.id as section_id,students.father_name,students.dob,students.gender,students.mobileno,categories.category,students.father_name,students.admission_date,students.email,students.religion,categories.id as categoryID,students.blood_group,students.height,students.weight,students.image,students.pan_no,students.last_school_address,students.certificate_issue_date,students.specially_abled,students.EWS,students.transfer_certificate_no,students.last_school_board,students.last_attend_class,students.last_school_name,students.single_girl');
        $this->db->from('students');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('student_session.session_id', $academy_session_id);
        $this->db->where('students.id', $id);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->join('categories', 'categories.id = students.category_id', 'left');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function studentdatastep2($id, $branchId)
    {
        $this->db->select('guardian_name,father_name,father_phone,father_occupation,mother_name,mother_phone,guardian_phone,mother_occupation,address,Profile_status,father_qualifaction,mother_qualification,father_email,mother_email,annual_income');
        $this->db->from('students');
        $this->db->where('students.created_by', $branchId);
        $this->db->where('students.id', $id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getCourseofStudent($id, $branchID)
    {
        $this->db->select('courses.id,courses.courses_name,courses.Courses_fees,admission_details.net_fees,admission_details.discount,admission_details.id as admission_detailsID');
        $this->db->from('courses');
        $this->db->join('admission_details', 'admission_details.course_id = courses.id');
        $this->db->where('admission_details.fk_branchID', $branchID);
        $this->db->where('admission_details.student_id', $id);
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getCourseFeesstructure($id, $branchID)
    {
        $this->db->select('course_fee_structure.title,course_fee_structure.amount');
        $this->db->from('course_fee_structure');
        $this->db->where('fk_courseID', $id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getemaiStructure($id, $branchID, $addmissionID)
    {
        $this->db->select('name,amount,emi_date,payment_date,status');
        $this->db->from('emi');
        $this->db->where('fk_student_id', $id);
        $this->db->where('fk_admission_id', $addmissionID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function student_Admission_emi($admssion_details, $emi_data, $collect_fess, $admissionFeesdetails, $previous_due, $previous_due_description, $active_session)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $this->db->select('id');
        $this->db->from('admission_details');
        $this->db->where('student_id', $admssion_details['student_id']);
        $this->db->where('session_id', $active_session);
        $this->db->where('fk_branchID ', $admssion_details['fk_branchId']);
        $query = $this->db->get();
        $result = $query->num_rows();
        $emi_ID = 0;
        $addmissionID = 0;
        if ($result == 0) {
            if ($this->db->insert('admission_details', $admssion_details)) {
                $addmissionID = $this->db->insert_id();
                if ($previous_due > 0) {
                    $previous_due_data = array(
                        'feetype_type' => 'Previous Due (' . $previous_due_description . ')',
                        'amount' => $previous_due,
                        'id' => 0,
                        'fk_admission_details_id' => $addmissionID
                    );
                    //$this->db->insert('admission_fees_details', $previous_due_data);
                    array_push($admissionFeesdetails, $previous_due_data);
                }
                foreach ($admissionFeesdetails as $key => $admissiondata) {

                    $admission_fees = array(
                        'fees_info' => $admissiondata['feetype_type'],
                        'amount' => $admissiondata['amount'],
                        'fk_fees_id' => $admissiondata['id'],
                        'fk_admission_details_id' => $addmissionID
                    );
                    $this->db->insert('admission_fees_details', $admission_fees);
                }

                $fullPayment = array(
                    'name' => 'Full Paymant',
                    'fk_admission_id' => $addmissionID,
                    'amount' => $admssion_details['net_fees'],
                    'fk_student_id' => $admssion_details['student_id'],
                    'emi_date' => date('Y-m-d'),
                    'payment_date' => date('Y-m-d H:i:s'),
                    'emi_discount' => $collect_fess['emi_discount'],
                    'status' => 'paid',
                );
                //print_r($fullPayment);exit;
                if ($this->db->insert('emi', $fullPayment)) {
                    $emi_ID = $this->db->insert_id();
                }


                if ($this->db->trans_status() === FALSE) {
                    $this->db->trans_rollback();
                    return false;
                } else {
                    $this->db->where('id', $admssion_details['student_id']);
                    $this->db->update('students', array('Profile_status' => 'Completed', 'steps' => '3'));
                    $this->db->trans_commit();
                    return array('addmissionID' => $addmissionID, 'emi_ID' => $emi_ID);
                }
            }
        } else {
            return false;
        }
    }

    public function fetchstudentCredentialtable($branchID, $offset, $perPage, $classID, $sectionID, $active_session, $keyword)
    {
        $this->db->distinct();
        $this->db->select('students.admission_no,students.firstname,students.lastname,students.id as id,classes.class,sections.section,users.username,users.username,users.password,users.id as edit_id');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('users', 'users.user_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');

        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('users.role', 'student');
        if ($classID != '') {
            $this->db->where('student_session.class_id', $classID);
        }
        if ($sectionID != '') {
            $this->db->where('student_session.section_id', $sectionID);
        }

        $this->db->where('students.Profile_status', 'Completed');
        if ($keyword != '') {
            $this->db->group_start();
            $this->db->like('students.admission_no', $keyword, false);
            $this->db->or_like('students.ec_no', $keyword, false);
            $this->db->or_like('students.roll_no', $keyword, false);
            $this->db->or_like('students.firstname', $keyword, false);
            $this->db->or_like('students.lastname', $keyword, false);
            $this->db->or_like('students.mobileno', $keyword, false);
            $this->db->or_like('students.guardian_phone', $keyword, false);
            $this->db->or_like('students.father_phone', $keyword, false);
            $this->db->or_like('students.mother_phone', $keyword, false);
            $this->db->or_like('students.gender', $keyword, false);
            $this->db->or_like('students.dob', $keyword, false);
            $this->db->group_end();
        }
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getStudentExceptCourseDue($studentsIds, $class, $section_id, $batch_id)
    {
        //  $this->db->select('students.id as student_id');
        $this->db->select('students.id as student_id,students.admission_date,students.category_id');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        if (is_array($studentsIds)) {
            if (count($studentsIds) > 0) {
                $this->db->where_not_in('students.id', $studentsIds);
            }
        }
        // if(count($studentsIds)>0)
        // {
        //     $this->db->where_not_in('students.id', $studentsIds);
        // }
        // if ($batch_id != '') {
        //     $this->db->where('student_session.fk_batch_id', $batch_id);
        // }
        if ($class != '') {
            $this->db->where('student_session.class_id', $class);
        }

        if ($section_id != '') {
            $this->db->where('student_session.section_id', $section_id);
        }
        $this->db->where('students.Profile_status', 'Completed');
        $query = $this->db->get();
        // echo $this->db->last_query();exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
            //return array_column($query->result_array(),"student_id");
        } else {
            return false;
        }
    }

    public function getTotalstudentHistory($branchID = NULL, $section_id = NULL, $class_id = NULL, $session = NULL)
    {
        $this->db->select('*');
        $this->db->from('student_history');
        $this->db->join('students', 'students.id = student_history.student_id', 'left');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('student_history.class_id', $class_id);
        if ($section_id != NULL) {
            $this->db->where('student_history.section_id', $section_id);
        }
        $this->db->where('student_history.session_id', $session);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $result;
        } else {
            return false;
        }
    }

    public function studentHistory($offset = NULL, $perPage = NULL, $branchID = NULL, $section_id = NULL, $class_id = NULL, $session = NULL)
    {
        $this->db->select('students.*, CONCAT(students.firstname, " ", students.lastname) as full_name,classes.class,sections.section');
        $this->db->from('student_history');
        $this->db->join('students', 'students.id = student_history.student_id', 'left');
        $this->db->join('student_session', 'student_session.student_id = students.id', 'left');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('student_history.class_id', $class_id);
        if ($section_id != NULL) {
            $this->db->where('student_history.section_id', $section_id);
        }
        $this->db->where('student_history.session_id', $session);
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function studentDetails($student_id)
    {
        $this->db->select('classes.class as Class_name,classes.id as Class_id,sections.section,categories.category as student_cat,students.*');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->join('categories', 'categories.id = students.category_id', 'left');
        //$this->db->join('batch', 'batch.id = student_session.fk_batch_id', 'left');
        $this->db->where('students.id', $student_id);
        $this->db->from('students');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function studentDetailsMarksheet($student_id)
    {
        $this->db->select('classes.class as Class_name,classes.id as Class_id,sections.section,categories.category as student_cat,students.firstname,students.lastname,students.image,students.gender,students.father_name,students.mother_name,students.mother_name,students.signature,students.height,students.weight,students.dob,students.admission_no,students.roll_no,students.religion');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->join('categories', 'categories.id = students.category_id', 'left');
        //$this->db->join('batch', 'batch.id = student_session.fk_batch_id', 'left');
        //$this->db->where("DATE(students.admission_date) BETWEEN '$start_date' AND '$end_date'");
        $this->db->where('students.id', $student_id);
        $this->db->from('students');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getstudentAdmissionDetails($student_id)
    {
        $this->db->select('students.admission_date,students.category_id');
        $this->db->where('students.id', $student_id);
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->from('students');
        $query = $this->db->get();
        // echo $this->db->last_query();exit;
        return $query->result_array();
    }
    public function studentDropdown($branchID, $section_id, $class_id)
    {
        $this->db->distinct();
        $this->db->select('students.id as value, CONCAT(students.firstname, " ", students.lastname) as label ');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->where('student_session.class_id', $class_id);
        $this->db->where('students.Profile_status', 'Completed');
        if ($section_id != '') {
            $this->db->where('student_session.section_id', $section_id);
        }
        $this->db->from('students');
        //    $this->db->group_by('students.id');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function studentDetailsByClassSection($class, $section, $student_id, $branchID, $academy_session_id)
    {
        // $this->db->distinct();
        // $this->db->select('students.id as student_id, CONCAT(students.firstname, " ", students.lastname) as student_full_name,students.roll_no,students.admission_no,classes.class,classes.id as class_id,sections.section,sections.id as session_id,student_session.current_status ');
        // $this->db->join('student_session', 'student_session.student_id = students.id');
        // $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        // $this->db->join('classes', 'classes.id = student_session.class_id');
        // $this->db->join('sections', 'sections.id = student_session.section_id');
        // if ($class != '') {
        //     $this->db->where('student_session.class_id', $class);
        // }

        // // i want to check if current_status  = 'promoted'  than this    $this->db->where('students.Profile_status', 'Completed'); should skip 

        // $this->db->where('students.Profile_status', 'Completed');
        // if ($section != '') {
        //     $this->db->where('student_session.section_id', $section);
        // }
        // if ($student_id != '') {
        //     $this->db->where('students.id', $student_id);
        // }
        // $this->db->where('student_session.session_id', $academy_session_id);
        // $this->db->where('student_session.fk_createdby', $branchID);
        // //$this->db->where('students.is_active', 'yes');
        // $this->db->from('students');
        // //    $this->db->group_by('students.id');
        // $query = $this->db->get();
        // // echo $this->db->last_query(); exit;
        // return $query->result_array();

        $this->db->distinct();
        $this->db->select('
            students.id as student_id,
            CONCAT(students.firstname, " ", students.lastname) as student_full_name,
            students.roll_no,
            students.admission_no,
            classes.class,
            classes.id as class_id,
            sections.section,
            sections.id as session_id,
            student_session.current_status
        ');

        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');

        // Class filter
        if ($class != '') {
            $this->db->where('student_session.class_id', $class);
        }

        // ✅ Conditional logic (IMPORTANT PART)
            $this->db->group_start();
            $this->db->where('student_session.current_status', 'promoted');
            $this->db->or_where('students.Profile_status', 'Completed');
            $this->db->group_end();

        // Section filter
        if ($section != '') {
            $this->db->where('student_session.section_id', $section);
        }

        // Student filter
        if ($student_id != '') {
            $this->db->where('students.id', $student_id);
        }

        // Other conditions
        $this->db->where('student_session.session_id', $academy_session_id);
    //    $this->db->where('student_session.fk_createdby', $branchID);

        // Optional
        // $this->db->where('students.is_active', 'yes');

        // Execute query
        $query = $this->db->get();

        // Debug (optional)
        // echo $this->db->last_query(); exit;

        return $query->result_array();
    }
    public function getLaststudentRollnumber($branchID)
    {
        $this->db->select("roll_no");
        $this->db->from('students');
        $this->db->where('created_by', $branchID);
        $this->db->order_by('roll_no', 'DESC');
        $this->db->limit(1);

        $query = $this->db->get();
        $result = $query->row_array();

        return $result;
    }

    public function getInoutsetting($branchID)
    {
        $this->db->select("*");
        $this->db->from('inoutsettings');
        $this->db->where('fk_adminid', $branchID);

        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getstudentDetails($student_id, $branchID)
    {
        $this->db->select('classes.class as Class_name,sections.section,students.*,student_session.id as student_session_id');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->where('students.id', $student_id);
        $this->db->where('students.created_by', $branchID);
        $this->db->from('students');
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getstudentDetailsAttendance($student_id, $branchID)
    {
        $this->db->select('classes.class as Class_name,sections.section,students.firstname,students.firstname,students.lastname,student_session.id as student_session_id');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->where('students.id', $student_id);
        $this->db->where('students.created_by', $branchID);
        $this->db->from('students');
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getstudentEbooklist($branchID, $studentID, $offset = NULL, $perPage = NULL)
    {
        $this->db->select('*');
        $this->db->where("student_session.student_id", $studentID);
        $this->db->from('student_session');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $alldata = $query->result_array();

            $this->db->select('*');
            $this->db->where("fk_branchID", $branchID);
            $this->db->where("class_id", $alldata[0]['class_id']);
            $this->db->where("section_id", $alldata[0]['section_id']);
            $this->db->where("status", 'Publish');
            $this->db->from('ebook');
            if ($offset != NULL || $perPage != NULL) {
                $this->db->order_by('id', 'DESC');
                $this->db->limit($perPage, $offset);
                $query = $this->db->get();
                $result = $query->num_rows();
                if ($result > 0) {
                    return $query->result_array();
                } else {
                    return false;
                }
            }
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                return $result;
            } else {
                return false;
            }
        } else {
            return false;
        }
    }

    public function checkStudentwithUser_name($user_name, $branchID)
    {
        $this->db->select('*');
        $this->db->where("users.username", $user_name);
        $this->db->where("users.created_byadmin", $branchID);
        $this->db->from('users');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function checkStudentwithadd_dob($admission_number, $dob, $studentID, $branchID)
    {
        $this->db->select("students.*,student_session.class_id,student_session.session_id");
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.id', $studentID);
        $this->db->where('students.admission_no', $admission_number);
        $this->db->where('students.dob', $dob);
        $query = $this->db->get();
        //echo $this->db->last_query();exit;
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function bulkupload($student_data, $class_id, $section_id, $active_session, $password)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $this->db->insert('students', $student_data);
        //echo $this->db->last_query();exit;
        $inserted_id = $this->db->insert_id();
        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return false;
        } else {

            //$student_password=get_random_password(10,10,true);
            $student_password = $password;

            $student_login = array(
                'created_byadmin' => $student_data['created_by'],
                'user_id' => $inserted_id,
                'username' => $student_data['guardian_phone'],
                //'username'=>'std'.$inserted_id,
                'password' => $student_password,
                'role' => 'student',
                'is_active' => 'yes'
            );
            $student_session = array(
                'fk_createdby' => $student_data['created_by'],
                'session_id' => $active_session,
                'ec_no' => $student_data['ec_no'],
                'mc_no' => 1,
                'is_active' => 'yes',
                'student_id' => $inserted_id,
                'class_id' => $class_id,
                'section_id' => $section_id
            );
            $student_history = array(
                'student_id' => $inserted_id,
                'session_id' => $active_session,
                'class_id' => $class_id,
                'section_id' => $section_id,
                'admission_date' => $student_data['admission_date'],
            );
            $this->db->insert('users', $student_login);
            $this->db->insert('student_session', $student_session);
            $this->db->insert('student_history', $student_history);
            if ($this->db->trans_status() === FALSE) {
                $this->db->trans_rollback();
                return false;
            } else {
                $this->db->trans_commit();
                return true;
            }
        }
    }
    public function getstudentLeavelist($branchID, $class_id, $session, $section_id = NULL, $offset = NULL, $perPage = NULL)
    {

        $this->db->select('students.*,CONCAT(students.firstname, " ", students.lastname) as full_name,classes.class,sections.section,settings.transefer_certificate_id,transfer_certificate.change_of_school,transfer_certificate.last_attendance,transfer_certificate.character_remark');
        $this->db->select('(CASE WHEN transfer_certificate.student_id IS NOT NULL THEN "present" ELSE "not_present" END) AS transfer_certificate_data');

        $this->db->from('student_history');
        $this->db->join('students', 'students.id = student_history.student_id', 'left');

        $this->db->join('transfer_certificate', 'transfer_certificate.student_id = students.id', 'left');
        $this->db->join('student_session', 'student_session.student_id = students.id', 'left');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->join('settings', 'settings.fk_branchId = students.created_by');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.is_active', 'no');
        $this->db->where('student_history.class_id', $class_id);
        if ($section_id != NULL) {
            $this->db->where('student_history.section_id', $section_id);
        }
        $this->db->where('student_history.session_id', $session);

        if ($offset != NULL || $perPage != NULL) {
            $this->db->limit($perPage, $offset);
            $this->db->order_by('students.id', 'desc');
            $query = $this->db->get();
            //  echo $this->db->last_query();exit;
            $result = $query->num_rows();
            if ($result > 0) {
                return $query->result_array();
            } else {
                return false;
            }
        }
        $query = $this->db->get();
        //  echo $this->db->last_query();exit;
        $results = $query->num_rows();
        if ($results > 0) {
            return $results;
        } else {
            return false;
        }
    }
    public function addSibling($student_id, $sibling_student_id)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        foreach ($sibling_student_id as $key => $sibling_id) {
            $arr = array(
                'student_id' => $student_id,
                'sibling_student_id' => $sibling_id
            );
            $this->db->insert('student_sibling', $arr);
        }
        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return false;
        } else {
            $this->db->trans_commit();
            return true;
        }
    }
    public function siblingList($student_id)
    {
        $query = $this->db->query("SELECT p.firstname,p.lastname,p.id as student_id,p.guardian_name,p.guardian_phone FROM students p JOIN student_sibling s ON (p.id = s.student_id OR p.id = s.sibling_student_id) WHERE (s.student_id = $student_id OR s.sibling_student_id = $student_id) AND p.id != $student_id;");
        return  $query->result_array();
    }
    public function siblingListAll($studentids, $student_id)
    {
        $this->db->select("students.id as student_id,students.firstname,students.lastname,students.guardian_name,students.guardian_phone");
        $this->db->from('students');
        $this->db->where_in('students.id', $studentids);
        $this->db->where('students.id!=', $student_id);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function siblingList_student_id($student_id)
    {
        $query = $this->db->query("SELECT p.id as student_id FROM students p JOIN student_sibling s ON (p.id = s.student_id OR p.id = s.sibling_student_id) WHERE (s.student_id = $student_id OR s.sibling_student_id = $student_id) AND p.id != $student_id;");
        return  $query->result_array();
    }
    public function getNoteBookListRows($branchID, $student_id)
    {
        $this->db->select('n.*');
        $this->db->from('notes n');
        $this->db->join('student_session ss', 'ss.class_id = n.class_id AND ss.section_id = n.section_id');
        $this->db->where('ss.student_id', $student_id);
        $this->db->where('n.fk_branchID', $branchID);

        $query = $this->db->get();
        return $query->num_rows();
    }
    public function getNotebookList($branchID, $student_id,  $offset = NULL, $perPage = NULL)
    {
        $this->db->select('n.*');
        $this->db->from('notes n');
        $this->db->join('student_session ss', 'ss.class_id = n.class_id AND ss.section_id = n.section_id');
        $this->db->where('ss.student_id', $student_id);
        $this->db->where('n.fk_branchID', $branchID);

        if ($offset != NULL || $perPage != NULL) {
            $this->db->limit($perPage, $offset);
            $this->db->order_by('n.id', 'desc');
        }
        $query = $this->db->get();
        return $query->result_array();
    }
    public function studentBasicDetails($studentId, $branchID)
    {
        $this->db->distinct();
        $this->db->select("students.id as student_id,students.firstname,students.lastname,students.image,students.admission_no,students.father_name,students.ec_no,students.admission_date,classes.class,sections.section,classes.id as class_id,students.category_id");
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id',);
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.id', $studentId);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function StudentMedicineDetails($studentId)
    {
        $this->db->select("students.id as student_id,students.firstname,students.lastname,students.image,students.father_name,students.ec_no,student_health_report.medicine,student_health_report.date_time,student_health_report.notes");
        $this->db->from('students');
        $this->db->join('student_health_report', 'student_health_report.fk_student_id = students.id');
        $this->db->where('student_health_report.fk_student_id', $studentId);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function allStudentMedicineDetails($branchID, $class_id, $section_id)
    {
        $this->db->select("students.id as student_id,students.firstname,students.lastname,students.image,students.father_name,students.ec_no,student_health_report.medicine,student_health_report.date_time,student_health_report.notes");
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('student_health_report', 'student_health_report.fk_student_id = student_session.student_id');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('student_session.class_id', $class_id);
        $this->db->where('student_session.section_id', $section_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function studentsearchbyClassSection($classID, $sectionID, $branchID)
    {
        $this->db->select('students.guardian_phone,students.guardian_name,students.admission_no,students.ec_no,students.roll_no,students.firstname,students.lastname,students.id as id,classes.id as class,sections.section,students.father_name,students.dob,students.gender,students.mobileno,categories.category,students.steps,students.Profile_status,student_session.section_id,"Continue" AS nextSessionStatus,"Pass" AS currentResult');
        $this->db->from('students');
        $this->db->where('students.created_by', $branchID);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->join('categories', 'categories.id = students.category_id', 'left');
        $this->db->where('student_session.class_id', $classID);
        $this->db->where('student_session.section_id', $sectionID);
        $this->db->where('students.is_active', 'yes');
        $this->db->order_by('students.firstname', 'ASC');
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        return $query->result_array();
    }
    public function sessiondropdown($branchID)
    {
        $this->db->select('id as value, name as label');
        $this->db->from('academy_years');
        $this->db->where('fk_branchID', $branchID);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function promotestudent($active_session, $session_id, $class_id, $students, $branchID)
    {
        $this->db->trans_begin();
        //print_r($students); exit;

        $this->db->select('readmission_charges');
        $this->db->from('settings');
        $this->db->where('fk_branchId', $branchID);
        $query = $this->db->get();
        $readmision_chrges = $query->result_array()[0]['readmission_charges'];
        foreach ($students as $value) {

            $this->db->select('id');
            $this->db->from('student_session');
            $this->db->where('student_session.student_id', $value['student_id']);
            $this->db->where('student_session.session_id', $active_session);
            $query = $this->db->get();
            
            $no_row = $query->num_rows();
            if ($no_row == 1) {
                $student_data= $query->result_array();
                $student_session_id =$student_data[0]['id'];
            //    echo  $student_session_id; exit;
                $student_session = array(
                    'student_id' => $value['student_id'],
                );
                if ($value['next_session_status'] == 'Continue') {
                    $student_session['section_id'] = $value['section_id'];
                    $student_session['is_active'] = 'yes';
                    $student_session['current_status'] = 'Active';
                    $student_session['session_id'] = $session_id;
                    $student_session['class_id'] = $class_id;
                    $student_session['fk_createdby'] = $branchID;

                    $student_status['is_active'] = 'yes';
                    

                } else {
                    $student_session['is_active'] = 'no';
                    $student_status['is_active'] = 'no';
                }

                //'section_id' => $value['section_id'],



                if ($value['next_session_status'] == 'Continue') {
                    $student_status['roll_no'] = $value['roll_no'];
                }

                if ($readmision_chrges == 'Yes') {
                    $student_status['is_active']='yes';
                    $student_status['Profile_status'] = 'Pending';
                    $student_status['steps'] = 2;
                }
                $student_history = array(
                    'student_id' => $value['student_id'],
                    'session_id' => $session_id,
                    'class_id' => $class_id,
                    'admission_date' => date('Y-m-d'),
                    'yearly_result' => $value['current_result'],
                    'next_session_status' => $value['next_session_status'],
                );

                //print_r($student_session); exit;
                if ($value['next_session_status'] == 'Continue') {
                    $status_arr = ['current_status' => 'Promoted'];
                    $student_history['section_id'] = $value['section_id'];
                    $this->db->update('student_session', $status_arr, array('id' => $student_session_id));
                    $this->db->insert('student_history', $student_history);
                    $this->db->insert('student_session', $student_session);
                } else {

                    $this->db->update('student_session', $student_session, array('student_id' => $value['student_id'], 'fk_createdby' => $branchID));
                }
                $this->db->update('students', $student_status, array('id' => $value['student_id'], 'created_by' => $branchID));
            }
        }
        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return false;
        } else {
            $this->db->trans_commit();
            return true;
        }
    }
    public function studentAuthorizedPersons($arr)
    {
        $this->db->select('id');
        $this->db->from('student_authorized_persons');
        $this->db->where('student_authorized_persons.id', $arr['fk_student_id']);
        $this->db->where('student_authorized_persons.mobile_no', $arr['mobile_no']);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $ID = $query->row()->id;
            if ($this->db->update('student_authorized_persons', $arr, array('id' => $ID))) {
                return true;
            } else {
                return false;
            }
        } else {
            if ($this->db->insert('student_authorized_persons', $arr)) {
                return true;
            } else {
                return false;
            }
        }
    }
    public function studentAuthorizedPersonslist($student_ids)
    {
        $this->db->select('*');
        $this->db->where_in('fk_student_id', $student_ids);
        $this->db->from('student_authorized_persons');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function studentGatePass($branchID)
    {
        $this->db->select('student_gatepass.id as student_gatepass_id, students.firstname,students.lastname,students.roll_no,students.admission_no,students.father_name,students.mother_name,students.father_phone,classes.class as class_name,sections.section as section_name,student_authorized_persons.full_name as authorized_persons_fullname,student_authorized_persons.relation as authorized_persons_relation,student_authorized_persons.mobile_no as authorized_persons_mobile_no,student_authorized_persons.biometric_verification,student_authorized_persons.notes as authorized_persons_notes,student_authorized_persons.govt_id_no,student_authorized_persons.govt_id_file,student_gatepass.date_time as genrated_date_time,student_gatepass.reason,student_gatepass.expected_return_date_time,student_gatepass.status');
        $this->db->from('student_gatepass');
        $this->db->join('students', 'students.id = student_gatepass.fk_student_id');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->join('student_authorized_persons', 'student_authorized_persons.id = student_gatepass.requested_by_id');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('student_gatepass.status', 'New');

        //$this->db->where('DATE(student_gatepass.date_time)',date('Y-m-d'));
        $this->db->order_by('student_gatepass.id', 'DESC');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function studentGatePassCount($branchID)
    {
        $this->db->select('COUNT(*) as total_rows');
        $this->db->from('student_gatepass');
        $this->db->join('students', 'students.id = student_gatepass.fk_student_id');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('student_gatepass.status', 'Generated');
        $query = $this->db->get();
        return $query->row()->total_rows;
    }
    public function studentGatePassList($branchID, $perPage, $offset)
    {
        //echo 1111;
        $this->db->select('student_gatepass.id as student_gatepass_id,  students.firstname,students.lastname,students.roll_no,students.admission_no,students.father_name,students.mother_name,students.father_phone,classes.class as class_name,sections.section as section_name,student_authorized_persons.full_name as authorized_persons_fullname,student_authorized_persons.relation as authorized_persons_relation,student_authorized_persons.mobile_no as authorized_persons_mobile_no,student_authorized_persons.biometric_verification,student_authorized_persons.notes as authorized_persons_notes,student_authorized_persons.govt_id_no,student_authorized_persons.govt_id_file,student_gatepass.date_time as genrated_date_time,student_gatepass.reason,student_gatepass.expected_return_date_time,student_gatepass.status');
        $this->db->from('student_gatepass');
        $this->db->join('students', 'students.id = student_gatepass.fk_student_id');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->join('student_authorized_persons', 'student_authorized_persons.id = student_gatepass.requested_by_id');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('student_gatepass.status', 'Generated');
        $this->db->limit($perPage, $offset);
        $this->db->order_by('student_gatepass.id', 'DESC');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getstudentInfoDetialsByEcnoMobile($branchID, $keywords)
    {
        $this->db->select('students.id as student_id, students.firstname,students.lastname,students.roll_no,students.admission_no,students.father_name,students.mother_name,students.father_phone,classes.class as class_name,sections.section as section_name');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->where('created_by', $branchID);
        $this->db->group_start();               // (
        $this->db->where('students.ec_no', $keywords);
        $this->db->or_where('students.guardian_phone', $keywords);
        $this->db->group_end();                 // )
        $query = $this->db->get();

        return $query->result_array();
    }
    public function getstudentTotalActiveSession($classID = null, $sectionID = null, $activeSession = NULL)
    {
        //$this->db->where('created_by', $branchID);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->where('student_session.class_id', $classID);
        if ($sectionID != '' || $sectionID != null) {
            $this->db->where('student_session.section_id', $sectionID);
        }
        $this->db->where('student_session.session_id', $activeSession);
        $this->db->where('student_session.current_status', 'Active');
        $this->db->where('students.is_active', 'yes');
        $this->db->from('students');
        $query = $this->db->get();
        $result = $query->num_rows();
        return $result;
    }

    public function cureentSessionStudentList($offset, $perPage, $classID = NULL, $sectionID = NULL, $active_session = NULL)
    {
        $this->db->select('students.guardian_phone,students.guardian_name,students.admission_no,students.ec_no,students.roll_no,students.firstname,students.lastname,students.id as id,classes.class,sections.section,students.father_name,students.dob,students.gender,students.mobileno,categories.category,students.steps,students.Profile_status');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->join('categories', 'categories.id = students.category_id');
        if ($classID !== null) {
            $this->db->where('student_session.class_id', $classID);
        }
        if ($sectionID != '' || $sectionID != null) {
            $this->db->where('student_session.section_id', $sectionID);
        }
        $this->db->where('student_session.session_id', $active_session);
        $this->db->where('student_session.current_status', 'Active');
        $this->db->where('students.is_active', 'yes');
        $this->db->limit($perPage, $offset);
        $this->db->order_by('students.firstname', 'ASC');
        $query = $this->db->get();
        //echo $this->db->last_query();exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
}
