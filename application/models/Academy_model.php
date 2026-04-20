<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class Academy_model extends CI_Model
{
	function __construct()
	{
		$this->load->database();
		parent::__construct();
	}

	public function fetchalldropdown($table, $admin_id)
	{
		$this->db->select('*');
		$this->db->from($table);
		$this->db->where('fk_branchID', $admin_id);
		$this->db->order_by('id', 'ASC');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function coursedropdown($branchID)
	{
		$this->db->select('id as value,courses_name as label');
		$this->db->from('courses');
		$this->db->where('fk_branchID', $branchID);
		$this->db->order_by('id', 'ASC');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function classdropdownlist($branchID)
	{
		$this->db->select('id as value,class as label');
		$this->db->from('classes');
		$this->db->where('fk_branchID', $branchID);
		$this->db->order_by('id', 'ASC');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function categoryDropdown($branchID)
	{
		$this->db->select('*');
		$this->db->from('categories');
		$this->db->where('fk_branchID', $branchID);
		$this->db->where('is_active', 'yes');
		$this->db->order_by('id', 'ASC');
		$query = $this->db->get();
		$result = $query->num_rows();
		return $query->result_array();
	}
	public function categoryDropdownNew($branchID)
	{
		$this->db->select('id as value, category as label');
		$this->db->from('categories');
		$this->db->where('fk_branchID', $branchID);
		$this->db->where('is_active', 'yes');
		$this->db->order_by('id', 'ASC');
		$query = $this->db->get();
		$result = $query->num_rows();
		return $query->result_array();
	}
	public function fetchsubjectlist($branchID)
	{
		$this->db->select('*');
		$this->db->from('class_subjects');
		$this->db->join('subjects', 'subjects.student_id = class_subjects.id');
		$this->db->where('student_session.fk_createdby', $branchID);
		// $this->db->where('student_session.section_id', $section_id);
		// $this->db->where('student_session.class_id', $class_id);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function addsection($branchID, $sections_data)
	{
		//  $this->db->trans_start();
		//  $this->db->trans_strict(FALSE);
		$this->db->select('id');
		$this->db->from('sections');
		$this->db->where('sections.fk_branchID', $branchID);
		$this->db->where('sections.section', $sections_data);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result == 0) {
			if ($this->db->insert('sections', array('fk_branchID' => $branchID, 'section' => $sections_data))) {
				//  if ($this->db->trans_status() === FALSE) {
				//        $this->db->trans_rollback();
				//        return false;
				//    } else {
				//    $this->db->trans_commit();
				return $this->db->insert_id();
				// }
			}
		} else {
			return false;
		}
	}
	public function assign_class_subjects($branchID, $class_id, $subject_id)
	{
		//  $this->db->trans_start();
		//  $this->db->trans_strict(FALSE);
		$this->db->select('id');
		$this->db->from('class_subjects');
		$this->db->where('branchID', $branchID);
		$this->db->where('class_id', $class_id);
		$this->db->where('subject_id', $subject_id);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result == 0) {
			if ($this->db->insert('class_subjects', array('branchID' => $branchID, 'class_id' => $class_id, 'subject_id' => $subject_id))) {
				return $this->db->insert_id();
			}
		} else {
			return false;
		}
	}

	public function sectionlist($branchID)
	{
		$this->db->select('*');
		$this->db->from('sections');
		$this->db->where('fk_branchID', $branchID);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function getClass($branchID)
	{
		$this->db->select('id,class');
		$this->db->from('classes');
		$this->db->where('fk_branchID', $branchID);
		$query = $this->db->get();
		// echo $this->db->last_query(); exit;
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function getClassSubject($class_id)
	{
		$this->db->select('subjects.id as subject_id,subjects.name as subject_name,subjects.is_practical,subjects.is_theory');
		$this->db->from('class_subjects');
		$this->db->where('class_subjects.class_id', $class_id);
		$this->db->join('subjects', 'class_subjects.subject_id = subjects.id');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function classSubjectdropdown($class_id)
	{
		$this->db->select('subjects.id as value ,subjects.name as label');
		$this->db->from('class_subjects');
		$this->db->where('class_subjects.class_id', $class_id);
		$this->db->join('subjects', 'class_subjects.subject_id = subjects.id');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function getClassSubjectdropdown($fk_branchID)
	{
		$this->db->select('subjects.id as value ,subjects.name as label');
		$this->db->from('subjects');
		$this->db->where('fk_branchID', $fk_branchID);
		$this->db->where('subjects.subject_type!=', 'extra_curricular_activities');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function SubjectExtracurricular($fk_branchID)
	{
		$this->db->select('subjects.id as value ,subjects.name as label');
		$this->db->from('subjects');
		$this->db->where('subject_type', 'extra_curricular_activities');
		$this->db->where('fk_branchID', $fk_branchID);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function sessionlist($branchID)
	{
		$this->db->select('academy_years.name');
		$this->db->from('branch_session');
		$this->db->join('academy_years', 'academy_years.id = branch_session.fk_academy_id');
		$this->db->where('branch_session.fk_branch_id', $branchID);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function addclass($branchID, $class_data)
	{
		$this->db->select('id');
		$this->db->from('classes');
		$this->db->where('classes.fk_branchID', $branchID);
		$this->db->where('classes.class', $class_data);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result == 0) {
			if ($this->db->insert('classes', array('fk_branchID' => $branchID, 'class' => $class_data, 'is_active' => 'yes'))) {
				$insertedID = $this->db->insert_id();
				return $insertedID;
			}
		} else {
			return false;
		}
	}
	public function addbatch($branchID, $data)
	{
		$name = $data['batch_name'];
		$this->db->trans_start();
		$this->db->trans_strict(FALSE);
		$this->db->select('id');
		$this->db->from('batch');
		$this->db->where('batch.fk_branchId', $branchID);
		$this->db->where('batch.batch_name', $name);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result == 0) {
			if ($this->db->insert('batch', $data)) {
				$insertedID = $this->db->insert_id();
				if ($this->db->trans_status() === FALSE) {
					$this->db->trans_rollback();
					return false;
				} else {
					$this->db->trans_commit();
					return $insertedID;
				}
			}
		} else {
			return false;
		}
	}
	public function getBatchTable($branchID, $offset, $perPage)
	{
		//$this->db->distinct();
		$this->db->select('batch.id as id, batch.batch_name,batch.start_time,batch.end_time,academy_years.name as academic_session,academy_years.start_date as session_start,academy_years.start_date as session_end');
		$this->db->from('batch');
		$this->db->join('academy_years', 'academy_years.id =  batch.academic_year');
		$this->db->where('batch.fk_branchId', $branchID);
		$this->db->limit($perPage, $offset);
		$this->db->group_by('batch.id');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function addsubjects($branchID, $data)
	{
		$name = $data['name'];
		$type = $data['type'];
		$this->db->trans_start();
		$this->db->trans_strict(FALSE);
		$this->db->select('id');
		$this->db->from('subjects');
		$this->db->where('subjects.fk_branchID', $branchID);
		$this->db->where('subjects.name', $name);
		$this->db->where('subjects.type', $type);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result == 0) {
			if ($this->db->insert('subjects', $data)) {
				$insertedID = $this->db->insert_id();
				if ($this->db->trans_status() === FALSE) {
					$this->db->trans_rollback();
					return false;
				} else {
					$this->db->trans_commit();
					return $insertedID;
				}
			}
		} else {
			return false;
		}
	}
	public function searchsectionoftheClass($class_id, $id)
	{
		$this->db->select('sections.section as label,sections.id as value');
		$this->db->from('class_sections');
		$this->db->where('class_sections.class_id', $class_id);
		$this->db->join('sections', 'sections.id = class_sections.section_id');
		$this->db->where('sections.fk_branchID', $id);
		$query = $this->db->get();
		// echo $this->db->last_query(); exit;
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function searchsectionoftheClassTeacher($teacherID, $classID, $branchID)
	{
		$this->db->distinct();
		$this->db->select('sections.section as label,sections.id as value');
		$this->db->from('teacher_subjects');
		$this->db->where('teacher_subjects.class_id', $classID);
		$this->db->where('teacher_subjects.fk_staff_id', $teacherID);
		$this->db->join('sections', 'sections.id = teacher_subjects.section_id');
		$this->db->where('sections.fk_branchID', $branchID);

		$query = $this->db->get();
		// echo $this->db->last_query(); exit;
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function gettechersSubject($branchID, $subject_id, $class_id, $section_id)
	{
		$this->db->distinct();
		$this->db->select('staff.id as value,CONCAT(staff.name," ",staff.surname) as label');
		$this->db->from('staff');
		$this->db->where('staff.fk_branchID', $branchID);
		$this->db->join('teacher_subjects', 'teacher_subjects.fk_staff_id = staff.id');
		$this->db->where('teacher_subjects.subject_id', $subject_id);
		$this->db->where('teacher_subjects.class_id', $class_id);
		$this->db->where('teacher_subjects.section_id', $section_id);

		$query = $this->db->get();
		//echo $this->db->last_query();exit;
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	// public function searchsectionoftheClassTeacher($teacherID, $classID, $branchID)
	// {
	// 	$this->db->select('sections.section as label,sections.id as value');
	// 	$this->db->from('class_teacher');
	// 	$this->db->where('class_teacher.class_id', $classID);
	// 	$this->db->where('class_teacher.staff_id', $teacherID);
	// 	$this->db->join('sections', 'sections.id = class_teacher.section_id');
	// 	$this->db->where('class_teacher.fk_branchID', $branchID);
	// 	$query = $this->db->get();
	// 	$result = $query->num_rows();
	// 	if ($result > 0) {
	// 		return $query->result_array();
	// 	} else {
	// 		return false;
	// 	}
	// }

	public function getTotalRows($table, $branchID)
	{
		$this->db->where('fk_branchID', $branchID);
		$this->db->from($table);
		$query = $this->db->get();
		$result = $query->num_rows();
		return $result;
	}
	public function fetchclasstable($branchID, $offset, $perPage)
	{
		$this->db->distinct();
		$this->db->select('classes.id,classes.class,GROUP_CONCAT(sections.section) AS sections');
		$this->db->from('classes');
		$this->db->where('classes.fk_branchID', $branchID);
		$this->db->join('class_sections', 'class_sections.class_id = classes.id', 'left');
		$this->db->join('sections', 'class_sections.section_id = sections.id', 'left');
		$this->db->group_by('classes.id,classes.class');
		//$this->db->order_by('sections.section' );
		$this->db->limit($perPage, $offset);
		$query = $this->db->get();
		//echo $this->db->last_query(); exit;

		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function fetchbatchtable($table, $branchID, $offset, $perPage)
	{
		$this->db->distinct();
		$this->db->select($table . '.id, ' . $table . '.class, GROUP_CONCAT(sections.section) AS sections');
		$this->db->from($table);
		$this->db->where($table . '.fk_branchID', $branchID);
		$this->db->join('subjects', 'subjects.id = ' . $table . '.subject_id');
		$this->db->join('sections', 'class_sections.section_id = ' . $table . '.class_id');
		$this->db->group_by($table . '.id, ' . $table . '.class');
		$this->db->limit($perPage, $offset);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function fetchcourseTable($branchID, $offset, $perPage)
	{
		$this->db->select('*');
		$this->db->from('courses');
		$this->db->where('courses.fk_branchID', $branchID);
		$this->db->limit($perPage, $offset);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	// public function coursedata($id, $branchID)
	// {
	// 	$this->db->distinct();
	// 	$this->db->select('courses.*, course_fee_structure.id as course_fee_structure_id, course_fee_structure.title, course_fee_structure.amount, courses_subjects.id as courses_subjects_id, courses_subjects.subject_id as subject_id, courses_subjects.class_id, subjects.name as subject_name, classes.class as classname');
	// 	$this->db->from('courses');
	// 	$this->db->where('courses.id', $id);
	// 	$this->db->where('courses.fk_branchID', $branchID);
	// 	$this->db->join('courses_subjects', 'courses_subjects.fk_coursesid = courses.id');
	// 	$this->db->join('course_fee_structure', 'course_fee_structure.fk_courseID = courses.id');
	// 	$this->db->join('classes', 'classes.id = courses_subjects.class_id');
	// 	$this->db->join('subjects', 'subjects.id = courses_subjects.subject_id');
	// 	$query = $this->db->get();
	// 	$result = $query->result_array();

	// 	$coursesData = array();
	// 	foreach ($result as $row) {
	// 		$courseName = $row['courses_name'];
	// 		$totalFees = $row['Courses_fees'];
	// 		$classID = $row['class_id'];
	// 		$subjectID = $row['subject_id'];


	// 		if (!isset($coursesData[$courseName])) {
	// 			$coursesData[$courseName] = array(
	// 				'course_name' => $courseName,
	// 				'total_fees' => $totalFees,
	// 				'subject' => array(),
	// 				'fees_list' => array(),
	// 			);
	// 		}

	// 		if (!isset($coursesData[$courseName]['subject'][$classID])) {
	// 			$coursesData[$courseName]['subject'][$classID] = array(
	// 				'id' => $classID,
	// 				'class' => $row['classname'],
	// 				'class_subject' => array(),
	// 			);
	// 		}


	// 		$coursesData[$courseName]['subject'][$classID]['class_subject'][] = array(
	// 			'subject_id' => $subjectID,
	// 			'subject_name' => $row['subject_name'],
	// 		);

	// 		$coursesData[$courseName]['fees_list'][] = array(
	// 			'name' => $row['title'],
	// 			'amount' => $row['amount'],
	// 		);
	// 	}


	// 	return array_values($coursesData);
	// }

	// public function coursedata($id, $branchID)
	// {
	// 	$this->db->distinct();
	// 	$this->db->select('courses.*, course_fee_structure.id as course_fee_structure_id, course_fee_structure.title, course_fee_structure.amount, courses_subjects.id as courses_subjects_id, courses_subjects.subject_id as subject_id, courses_subjects.class_id, subjects.name as subject_name, classes.class as classname');
	// 	$this->db->from('courses');
	// 	$this->db->where('courses.id', $id);
	// 	$this->db->where('courses.fk_branchID', $branchID);
	// 	$this->db->join('courses_subjects', 'courses_subjects.fk_coursesid = courses.id');
	// 	$this->db->join('course_fee_structure', 'course_fee_structure.fk_courseID = courses.id');
	// 	$this->db->join('classes', 'classes.id = courses_subjects.class_id');
	// 	$this->db->join('subjects', 'subjects.id = courses_subjects.subject_id');
	// 	$query = $this->db->get();
	// 	$result = $query->result_array();

	// 	$coursesData = array();
	// 	foreach ($result as $row) {
	// 		$courseName = $row['courses_name'];
	// 		$totalFees = $row['Courses_fees'];

	// 		if (!isset($coursesData[$courseName])) {
	// 			$coursesData[$courseName] = array(
	// 				'course_name' => $courseName,
	// 				'total_fees' => $totalFees,
	// 				'subject' => array(),
	// 				'fees_list' => array(),
	// 			);
	// 		}
	// 		$classID = $row['class_id'];
	// 		$subjectID = $row['subject_id'];

	// 		if (!isset($coursesData[$courseName]['subject'][$classID])) {
	// 			$coursesData[$courseName]['subject'][$classID] = array(
	// 				'id' => $classID,
	// 				'class' => $row['classname'],
	// 				'class_subject' => array(),
	// 			);
	// 		}
	// 		if (!isset($coursesData[$courseName]['subject'][$classID]['class_subject'][$subjectID])) {
	// 			$coursesData[$courseName]['subject'][$classID]['class_subject'][$subjectID] = array(
	// 				'subject_id' => $subjectID,
	// 				'subject_name' => $row['subject_name'],
	// 			);
	// 		}
	// 		$feesEntry = array(
	// 			'name' => $row['title'],
	// 			'amount' => $row['amount'],
	// 		);
	// 		if (!in_array($feesEntry, $coursesData[$courseName]['fees_list'])) {
	// 			$coursesData[$courseName]['fees_list'][] = $feesEntry;
	// 		}
	// 	}
	// 	return array_values($coursesData);
	// }
	public function getCourse($id, $branchID)
	{
		$this->db->select('id,courses_name,Courses_fees');
		$this->db->from('courses');
		$this->db->where('fk_branchID', $branchID);
		$this->db->where('id', $id);
		$query = $this->db->get();
		// echo $this->db->last_query(); exit;
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function getBatch($id, $branchID)
	{
		$this->db->select('id,batch_name,academic_year');
		$this->db->from('batch');
		$this->db->where('fk_branchID', $branchID);
		$this->db->where('id', $id);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function getBatchClass($id, $branchID)
	{

		$this->db->distinct();
		$this->db->select('classes.id classID,classes.class');
		$this->db->from('batch_subjects');
		$this->db->join('classes', 'classes.id = batch_subjects.class_id');
		//$this->db->where('batch_subjects.fk_branchId', $branchID);
		$this->db->where('batch_subjects.fk_batch_id', $id);
		//$this->db->('batch_subjects.class_id');

		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function getBatchSubject($id, $branchID, $classid)
	{
		//	$this->db->distinct();
		$this->db->select('subjects.name as subject_name,subjects.id as subjectID');
		$this->db->from('batch_subjects');
		$this->db->join('subjects', 'subjects.id = batch_subjects.subject_id');
		//$this->db->where('batch_subjects.fk_branchId', $branchID);
		$this->db->where('batch_subjects.fk_batch_id', $id);
		$this->db->where('batch_subjects.class_id', $classid);
		$query = $this->db->get();
		$result = $query->num_rows();

		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function getCourseClass($id, $branchID)
	{
		$this->db->distinct();
		$this->db->select('classes.id classID,classes.class');
		$this->db->from('courses_subjects');
		$this->db->join('classes', 'classes.id = courses_subjects.class_id');
		$this->db->where('courses_subjects.fk_branch_id', $branchID);
		$this->db->where('courses_subjects.fk_coursesid', $id);
		$this->db->group_by('courses_subjects.class_id');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function getCourseSubject($id, $branchID, $classid)
	{
		//$this->db->distinct();
		$this->db->select('subjects.name as subject_name,subjects.id as subjectID');
		$this->db->from('courses_subjects');
		$this->db->join('subjects', 'subjects.id = courses_subjects.subject_id');
		$this->db->where('courses_subjects.fk_branch_id', $branchID);
		$this->db->where('courses_subjects.fk_coursesid', $id);
		$this->db->where('courses_subjects.class_id', $classid);
		$query = $this->db->get();
		$result = $query->num_rows();

		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function getCourseFees($id)
	{
		//	$this->db->distinct();
		$this->db->select('course_fee_structure.title,course_fee_structure.amount');
		$this->db->from('course_fee_structure');
		$this->db->where('course_fee_structure.fk_courseID', $id);
		$query = $this->db->get();
		$result = $query->num_rows();

		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function addcourse($branchID, $insert_array)
	{
		if ($this->db->insert('courses', $insert_array)) {
			return $insertedID = $this->db->insert_id();

			// $name = $insert_array['courses_name'];
			// $this->db->trans_start();
			// $this->db->trans_strict(FALSE);
			// $this->db->select('id');
			// $this->db->from('courses');
			// $this->db->where('courses.fk_branchId', $branchID);
			// $this->db->where('courses.courses_name', $name);
			// $query = $this->db->get();
			// $result = $query->num_rows();
			// if($result==0){
			// if($this->db->insert('courses',$data))
			// {	
			// 	$insertedID = $this->db->insert_id();
			// 	if ($this->db->trans_status() === FALSE) {
			// 		$this->db->trans_rollback();
			// 		return false;
			// 	} else {
			// 		$this->db->trans_commit();
			// 		return $insertedID;
			// 	}  
			// }
			// }else
			// {
			// return false;
			// }
		}
	}
	public function editcourse($branchID, $insert_array, $id)
	{
		$this->db->select('*');
		$this->db->from('courses');
		$this->db->where('id', $id);
		$query = $this->db->get();
		$result = $query->num_rows();

		if ($result > 0) {
			$this->db->where('id', $id);
			$this->db->update('courses', $insert_array);

			$this->db->select('*');
			$this->db->from('courses_subjects');
			$this->db->where('fk_coursesid', $id);
			$query = $this->db->get();
			$result = $query->num_rows();
			if ($result > 0) {
				$this->db->where('fk_coursesid', $id);
				$this->db->delete('courses_subjects');
			}

			$this->db->select('*');
			$this->db->from('course_fee_structure');
			$this->db->where('fk_courseID', $id);
			$query = $this->db->get();
			$result = $query->num_rows();
			if ($result > 0) {
				$this->db->where('fk_courseID', $id);
				$this->db->delete('course_fee_structure');
			}
			return $id;
		} else {
			return false;
		}
	}

	public function editbatch($branchID, $insert_array, $id)
	{
		$this->db->select('*');
		$this->db->from('batch');
		$this->db->where('id', $id);
		$query = $this->db->get();
		$result = $query->num_rows();

		if ($result > 0) {
			$this->db->where('id', $id);
			$this->db->update('batch', $insert_array);

			$this->db->select('*');
			$this->db->from('batch_subjects');
			$this->db->where('fk_batch_id', $id);
			$query = $this->db->get();
			$result = $query->num_rows();
			if ($result > 0) {
				$this->db->where('fk_batch_id', $id);
				$this->db->delete('batch_subjects');
			}
			return $id;
		} else {
			return false;
		}
	}
	public function courseDelete($id, $branchID)
	{
		$this->db->select('*');
		$this->db->from('courses');
		$this->db->where('id', $id);
		$this->db->where('fk_branchId', $branchID);
		$query = $this->db->get();
		$result = $query->num_rows();

		if ($result > 0) {
			$this->db->where('id', $id);
			$this->db->delete('courses');

			$this->db->select('*');
			$this->db->from('courses_subjects');
			$this->db->where('fk_coursesid', $id);
			$query = $this->db->get();
			$result = $query->num_rows();
			if ($result > 0) {
				$this->db->where('fk_coursesid', $id);
				$this->db->delete('courses_subjects');
			}

			$this->db->select('*');
			$this->db->from('course_fee_structure');
			$this->db->where('fk_courseID', $id);
			$query = $this->db->get();
			$result = $query->num_rows();
			if ($result > 0) {
				$this->db->where('fk_courseID', $id);
				$this->db->delete('course_fee_structure');
			}
			return true;
		} else {
			return false;
		}
	}

	public function deleteclass($id)
	{
		$this->db->select('*');
		$this->db->from('classes');
		$this->db->where('id', $id);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			$this->db->where('class_id', $id);
			$this->db->delete('class_sections');


			$this->db->where('id', $id);
			$this->db->delete('classes');

			return true;
		} else {
			return false;
		}
	}
	public function fetchbatchClassSubject($id, $branchID)
	{
		$this->db->select('batch_subjects.*,subjects.name as subject,subjects.id as subject_id,classes.class,classes.id as class_id,');
		$this->db->from('batch_subjects');
		$this->db->join('subjects', 'subjects.id = batch_subjects.subject_id');
		$this->db->join('classes', 'classes.id = batch_subjects.class_id');
		//	$this->db->where('batch_subjects.fk_branchId', $branchID);
		$this->db->where('batch_subjects.fk_batch_id', $id);
		$query = $this->db->get();
		$result = $query->num_rows();

		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function showclassdata($id, $branchID)
	{
		$this->db->select('classes.id,classes.class,sections.section,sections.id as section_id');
		$this->db->from('classes');
		$this->db->where('classes.fk_branchID', $branchID);
		$this->db->where('classes.id', $id);
		$this->db->join('class_sections', 'class_sections.class_id = classes.id', 'left');
		$this->db->join('sections', 'class_sections.section_id = sections.id', 'left');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function updateclassSection($classsectiondata, $id)
	{
		$this->db->select('*');
		$this->db->from('class_sections');
		$this->db->where('class_id', $id);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			$this->db->where('class_id', $id);
			$this->db->delete('class_sections');
			foreach ($classsectiondata as $key => $val) {
				$this->db->insert('class_sections', $val);
			}
			return $this->db->insert_id();
		} else {
			return false;
		}
	}

	public function fetchholidayList($branchID, $session)
	{
		$this->db->select('*');
		$this->db->from('holidays');
		$this->db->where('created_by', $branchID);
		$this->db->where('session', $session);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function  getSubjectsbyclass($branchID, $class_id)
	{
		$this->db->select('subjects.id as value,subjects.name as label,subjects.is_practical,subjects.is_theory');
		$this->db->from('class_subjects');
		$this->db->where('class_subjects.class_id', $class_id);
		$this->db->where('class_subjects.branchID', $branchID);
		$this->db->join('subjects', 'class_subjects.subject_id = subjects.id');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function getSubjectsbyclassNew($branchID)
	{
		// $this->db->distinct();
		// $this->db->select('classes.id,class_subjects.id, subjects.id as subject_id,classes.id as class_id,classes.class,subjects.name as subject_name');
		// $this->db->from('class_subjects');
		// //$this->db->where('class_subjects.class_id', $class_id);
		// $this->db->where('class_subjects.branchID', $branchID);
		// $this->db->join('classes', 'classes.id = class_subjects.class_id', 'left');
		// $this->db->join('subjects', 'class_subjects.subject_id = subjects.id', 'left');
		// $query = $this->db->get();
		// $result = $query->num_rows();
		// if ($result > 0) {
		// 	return $query->result_array();
		// } else {
		// 	return false;
		// }

		$this->db->distinct();
		$this->db->select('classes.id as class_id,classes.class,GROUP_CONCAT(subjects.name) AS subject_name');
		$this->db->from('classes');
		$this->db->where('classes.fk_branchID', $branchID);
		$this->db->join('class_subjects', 'class_subjects.class_id = classes.id', 'left');
		$this->db->join('subjects', 'subjects.id = class_subjects.subject_id', 'left');
		$this->db->group_by('classes.id,classes.class');
		//$this->db->order_by('sections.section' );
		//$this->db->limit($perPage, $offset);
		$query = $this->db->get();
		//echo $this->db->last_query(); exit;

		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function editSubjectsbyClass($branchID, $class_id)
	{
		$this->db->select('class_subjects.id,class_subjects.subject_id');
		$this->db->from('class_subjects');
		$this->db->where('class_subjects.class_id', $class_id);
		$this->db->where('class_subjects.branchID', $branchID);
		$this->db->group_by(array('class_subjects.id', 'class_subjects.subject_id'));
		$query = $this->db->get();
		//echo $this->db->last_query(); exit;
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function getstudentClasssubjectByStudentId($branchID, $student_id,$active_session)
	{
		$this->db->distinct();
		$this->db->select('subjects.id as value,subjects.name as label');
		$this->db->from('students');
		$this->db->where('students.id', $student_id);
		$this->db->where('students.created_by', $branchID);
		$this->db->join('student_session', 'student_session.student_id = students.id');
		//$this->db->join('academy_years', 'academy_years.id = student_session.session_id');
		$this->db->join('class_subjects', 'class_subjects.class_id = student_session.class_id');
		$this->db->join('subjects', 'subjects.id = class_subjects.subject_id');
		$this->db->where('subjects.subject_type!=', 'extra_curricular_activities');
		$this->db->where('student_session.active_session_id', $active_session);
		$this->db->group_by(array('subjects.id', 'subjects.name'));
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function getstudentClasssubjectByStudentIdGetAssignedSubject($branchID, $student_id,$subject_ids,$active_session)
	{
		//$this->db->distinct();
		$this->db->select('subjects.id as value,subjects.name as label');
		$this->db->from('students');
		$this->db->where('students.id', $student_id);
		$this->db->where('students.created_by', $branchID);
		if(is_array($subject_ids))
		{
			$this->db->where_not_in('subjects.id', $subject_ids);
		}
		
		$this->db->join('student_session', 'student_session.student_id = students.id');
		$this->db->where('student_session.active_session_id', $active_session);
		//$this->db->join('academy_years', 'academy_years.id = student_session.session_id');
		$this->db->join('class_subjects', 'class_subjects.class_id = student_session.class_id');
		$this->db->join('subjects', 'subjects.id = class_subjects.subject_id');
		$this->db->group_by(array('subjects.id', 'subjects.name'));
		$query = $this->db->get();
		//echo $this->db->last_query();exit;
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function removeAssignStudentSubject($branchID, $student_id,$active_session)
	{
		$this->db->select('subject_id');
		$this->db->from('student_subject_not_assigned');
		$this->db->where('student_subject_not_assigned.fk_student_id', $student_id);
		$this->db->where('student_subject_not_assigned.active_session_id', $active_session);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return array_column($query->result_array(), 'subject_id');
		} else {
			return false;
		}
	}
	public function unAssigneStudentSubject($subject_ids,$student_id)
	{
		$this->db->delete('student_subject_not_assigned');
		$this->db->where('student_subject_not_assigned.fk_student_id', $student_id);
		$this->db->where_in('subject_id', $subject_ids);
	//	$this->db->where('branchID', $branchID);
		return true;
	}
	public function updateAssignSubject($branchID, $class_id, $subject)
	{
		$this->db->trans_start();
		$this->db->trans_strict(FALSE);
		$this->db->where('class_id', $class_id);
		$this->db->where('branchID', $branchID);
		if ($this->db->delete('class_subjects')) {
			foreach ($subject as $key => $subject_id) {
				$insertUpdatedSubject = array(
					'branchID' => $branchID,
					'class_id' => $class_id,
					'subject_id' => $subject_id
				);
				$this->db->insert('class_subjects', $insertUpdatedSubject);
			}
			if ($this->db->trans_status() === FALSE) {
				$this->db->trans_rollback();
				return false;
			} else {
				$this->db->trans_commit();
				return true;
			}
		}
	}

	public function getteacher($branchID)
	{
		$this->db->select('id as value,CONCAT(name," ",surname) AS label');
		$this->db->from('staff');
		$this->db->where('fk_roleid', 3);
		$this->db->where('fk_branchID', $branchID);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function addholiday($holidaysData)
	{
		$this->db->select('*');
		$this->db->from('holidays');
		$this->db->where('session', $holidaysData['session']);
		$this->db->where('created_by', $holidaysData['created_by']);
		$this->db->where('start_date', $holidaysData['start_date']);
		$this->db->where('end_date', $holidaysData['end_date']);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return false;
		} else {
			$this->db->insert('holidays', $holidaysData);
			return $this->db->insert_id();
		}
	}

	public function getdaysDropdown()
	{
		$this->db->select('id as value,name as label');
		$this->db->from('week_days');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function getClassforAssignMarksSheetType($branchID)
	{
		$this->db->select('fk_class_id');
		$this->db->from('assign_marksheet_class');
		$this->db->where('fk_branch_id', $branchID);
		$query = $this->db->get();
		$result = $query->num_rows();
		return array_column($query->result_array(), "fk_class_id");
	}
	public function getClassExceptAssign($branchID, $class_ids)
	{
		$this->db->select('classes.id as value, classes.class as label');
		$this->db->from('classes');
		$this->db->where('fk_branchID', $branchID);
		if (is_array($class_ids)) {
			if (count($class_ids) > 0) {
				$this->db->where_not_in('classes.id', $class_ids);
			}
		}

		$query = $this->db->get();
		return $query->result_array();
	}

	public function classDropdownaccordingTeacher($branchID, $staffID)
	{
		$this->db->distinct();
		$this->db->select('classes.id as value,classes.class as label');
		$this->db->from('teacher_subjects');
		$this->db->where('teacher_subjects.fk_staff_id', $staffID);
		$this->db->where('teacher_subjects.is_active', 'Yes');
		$this->db->join('classes', 'classes.id = teacher_subjects.class_id', 'left');

		$query = $this->db->get();
		//echo $this->db->last_query(); exit;
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function classDropdownaccordingclassTeacher($branchID, $staffID)
	{
		$this->db->distinct();
		$this->db->select('classes.id as value,classes.class as label');
		$this->db->from('teacher_subjects');
		$this->db->where('teacher_subjects.fk_staff_id', $staffID);
		// $this->db->where('class_teacher.fk_branchID', $branchID);
		$this->db->join('classes', 'classes.id = teacher_subjects.class_id');
		$this->db->join('staff', 'staff.fk_branchID = classes.fk_branchID');
		$this->db->where('staff.fk_branchID', $branchID);

		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	// public function classDropdownaccordingclassTeacher($branchID, $staffID)
	// {
	// 	$this->db->select('classes.id as value,classes.class as label');
	// 	$this->db->from('class_teacher');
	// 	$this->db->where('class_teacher.staff_id', $staffID);
	// 	$this->db->where('class_teacher.fk_branchID', $branchID);
	// 	$this->db->join('classes', 'classes.id = class_teacher.class_id');
	// 	$this->db->group_by('class_teacher.class_id');

	// 	$query = $this->db->get();
	// 	$result = $query->num_rows();
	// 	if ($result > 0) {
	// 		return $query->result_array();
	// 	} else {
	// 		return false;
	// 	}
	// }

	public function getteacherID($id, $branchID)
	{
		$this->db->select('id');
		$this->db->from('staff');
		$this->db->where('staff.id', $id);
		$this->db->where('staff.fk_branchID', $branchID);

		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function getteacherClass($id)
	{
		$this->db->distinct();
		$this->db->select('classes.id as value,classes.class as label');
		$this->db->from('teacher_subjects');
		$this->db->where('teacher_subjects.fk_staff_id', $id);
		$this->db->where('teacher_subjects.is_active', 'Yes');
		$this->db->join('classes', 'classes.id = teacher_subjects.class_id');

		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function getteacherClasssubject($teacher_id, $class)
	{
		$this->db->distinct();
		$this->db->select('subjects.id as value,subjects.name as label');
		$this->db->from('teacher_subjects');
		$this->db->where('teacher_subjects.fk_staff_id', $teacher_id);
		$this->db->where('teacher_subjects.class_id', $class);
		$this->db->where('teacher_subjects.is_active', 'Yes');
		$this->db->join('subjects', 'subjects.id = teacher_subjects.subject_id');

		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function getTeacherDetailsbyClassID($branchID, $class, $section_id)
	{
		$this->db->distinct();
		$this->db->select('staff.id,CONCAT(name," ",surname) as teacher_name');
		$this->db->from('teacher_subjects');
		$this->db->where('teacher_subjects.class_id', $class);
		$this->db->where('teacher_subjects.section_id', $section_id);
		$this->db->where('teacher_subjects.is_active', 'Yes');
		$this->db->join('staff', 'staff.id = teacher_subjects.fk_staff_id');
		$this->db->where('staff.fk_branchID', $branchID);

		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function getTeacherDetailssubjectbyClassID($branchID, $id, $class, $section_id)
	{
		$this->db->distinct();
		$this->db->select('teacher_subjects.id as id,subjects.id as subject_id,subjects.name as subject,subjects.code');
		$this->db->from('teacher_subjects');
		$this->db->where('teacher_subjects.fk_staff_id', $id);
		$this->db->where('teacher_subjects.class_id', $class);
		// $this->db->group_start();
		$this->db->where('teacher_subjects.section_id', $section_id);
		// $this->db->or_where('teacher_subjects.section_id', 0); 
		// $this->db->or_where('teacher_subjects.section_id IS NULL');
		// $this->db->group_end();
		$this->db->where('teacher_subjects.is_active', 'Yes');
		$this->db->join('subjects', 'subjects.id = teacher_subjects.subject_id');
		$this->db->join('staff', 'staff.id = teacher_subjects.fk_staff_id');
		$this->db->where('staff.fk_branchID', $branchID);

		$query = $this->db->get();
		// echo $this->db->last_query(); exit;
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function gettransferCertificatebyStudentID($studentID)
	{
		$this->db->select('fee_receipt_info.school_Code,fee_receipt_info.affliated_number,fee_receipt_info.email_id as school_email,fee_receipt_info.address as school_full_address,fee_receipt_info.principal_signature,fee_receipt_info.stamp,classes.id as class_id,transfer_certificate.*,transfer_certificate.id as transfer_certificate_id,classes.class,settings.name as school_name,settings.address as school_address,settings.logo,classes.class as last_class,CONCAT(students.firstname," ",students.lastname) as student_name,students.dob,students.mother_name,students.father_name,students.religion,students.admission_date,students.admission_no,students.image,settings.transefer_certificate_id,students.ec_no,students.UDISE as appar_no,students.address,  1 as template_id');
		$this->db->from('transfer_certificate');
		$this->db->where('transfer_certificate.student_id', $studentID);
		$this->db->join('students', 'students.id = transfer_certificate.student_id');
		$this->db->join('student_session', 'student_session.student_id = students.id');
		$this->db->join('academy_years', 'academy_years.id = student_session.session_id');
		$this->db->join('classes', 'classes.id = student_session.class_id');
		$this->db->join('settings', 'settings.fk_branchId = students.created_by');
		$this->db->join('fee_receipt_info', 'fee_receipt_info.fk_branchID = students.created_by');
		$this->db->where('academy_years.status', 'Active');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->row_array();
		} else {
			return false;
		}
	}

	public function getclasswithSectionValue($branchID)
	{
		$this->db->select('sections.id as section_id,classes.id as class_id,CONCAT(classes.class,"(",sections.section,")") as label');
		$this->db->from('classes');
		$this->db->where('classes.fk_branchID', $branchID);
		$this->db->where('classes.is_active', 'Yes');
		$this->db->join('class_sections', 'class_sections.class_id = classes.id');
		$this->db->join('sections', 'sections.id = class_sections.section_id');
		$this->db->order_by('classes.id', 'ASC');
		$this->db->order_by('sections.id', 'ASC');

		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function insertTeacherSubjects($data)
	{
		$this->db->select('*');
		$this->db->from('teacher_subjects');
		$this->db->where('class_id', $data['class_id']);
		$this->db->where('section_id', $data['section_id']);
		$this->db->where('fk_staff_id', $data['fk_staff_id']);
		$this->db->where('session_id', $data['session_id']);
		$this->db->where('subject_id', $data['subject_id']);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return true;
		} else {
			$this->db->insert('teacher_subjects', $data);
			return $this->db->insert_id();
		}
	}


	public function getlastclassofStudent($student_id)
	{
		$this->db->select('classes.class as last_class,CONCAT(students.firstname," ",students.lastname) as student_name,students.dob,students.mother_name,students.father_name,students.religion,students.admission_date');
		$this->db->from('student_session');
		$this->db->join('classes', 'classes.id = student_session.class_id');
		$this->db->join('students', 'students.id = student_session.student_id');
		$this->db->where('student_session.student_id', $student_id);
		$this->db->where('student_session.is_active', 'no');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->row_array();
		} else {
			return false;
		}
	}
	public function getfirstclassofStudent($student_id)
	{
		$this->db->select('classes.class as first_class');
		$this->db->from('student_history');
		$this->db->where('student_history.student_id', $student_id);
		$this->db->join('classes', 'classes.id = student_history.class_id');

		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->row_array();
		} else {
			return false;
		}
	}

	public function getlastpaidmonthofStudent($student_id, $branchID)
	{
		$this->db->select('fee_collect_for');
		$this->db->from('student_fees_master');
		$this->db->join('students', 'students.id = student_fees_master.student_id');
		$this->db->where('student_fees_master.student_id', $student_id);
		$this->db->where('students.created_by', $branchID);
		$this->db->order_by('student_fees_master.id', 'DESC');
		$this->db->limit(1);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->row_array();
		} else {
			return false;
		}
	}

	public function getschoolconsetionofStudent($student_id, $branch_id)
	{
		$this->db->select('discount');
		$this->db->from('admission_details');
		$this->db->where('admission_details.student_id', $student_id);
		$this->db->where('admission_details.fk_branchID', $branch_id);
		$this->db->order_by('admission_details.id', 'DESC');
		$this->db->limit(1);
		// echo $this->db->last_query();exit;
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->row_array();
		} else {
			return false;
		}
	}

	public function insertClassTeacher($sections, $class_id, $teacher_id, $branchID, $status)
	{
		$this->db->trans_start();
		$this->db->trans_strict(FALSE);
		if ($status == 'Yes') {
			$classteacherData = array(
				'class_id' => $class_id,
				'section_id' => $sections,
				'staff_id' => $teacher_id,
				'fk_branchID' => $branchID
			);
			$this->db->select('*');
			$this->db->from('class_teacher');
			$this->db->where('class_id', $class_id);
			$this->db->where('section_id', $sections);
			$this->db->where('fk_branchID', $branchID);
			$query = $this->db->get();
			$result = $query->num_rows();
			if ($result > 0) {
				$this->db->select('*');
				$this->db->from('class_teacher');
				$this->db->where('class_id', $class_id);
				$this->db->where('section_id', $sections);
				$this->db->where('fk_branchID', $branchID);
				$this->db->where('staff_id', $teacher_id);
				$query = $this->db->get();
				$result = $query->num_rows();
				if ($result > 0) {
					$this->db->trans_commit();
				    return true;
				} else {
					$this->db->where('class_id', $class_id);
					$this->db->where('section_id', $sections);
					$this->db->where('fk_branchID', $branchID);
				    $this->db->delete('class_teacher');
					$this->db->insert('class_teacher', $classteacherData);
					$this->db->trans_commit();
				    return true;
				}
			} else {
				$this->db->insert('class_teacher', $classteacherData);
			}
			if ($this->db->trans_status() === FALSE) {
				$this->db->trans_rollback();
				return false;
			} else {
				$this->db->trans_commit();
				return true;
			}
		} else {
			$this->db->select('*');
			$this->db->from('class_teacher');
			$this->db->where('class_id', $class_id);
			$this->db->where('section_id', $sections);
			$this->db->where('fk_branchID', $branchID);
			$this->db->where('staff_id', $teacher_id);
			$query = $this->db->get();
			$result = $query->num_rows();
			if ($result > 0) {
				$this->db->where('class_id', $class_id);
				$this->db->where('section_id', $sections);
				$this->db->where('fk_branchID', $branchID);
				$this->db->where('staff_id', $teacher_id);
				$this->db->delete('class_teacher');
			}
			if ($this->db->trans_status() === FALSE) {
				$this->db->trans_rollback();
				return false;
			} else {
				$this->db->trans_commit();
				return true;
			}
		}
	}
	public function getclassteacherdata($branchID, $teacher_id, $class_id, $section)
	{
		$this->db->select('*');
		$this->db->from('class_teacher');
		$this->db->where('class_id', $class_id);
		$this->db->where('section_id', $section);
		$this->db->where('fk_branchID', $branchID);
		$this->db->where('staff_id', $teacher_id);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return true;
		} else {
			return false;
		}
	}

	public function getSubjectDetailsbyClassIDandTeacherID($branchID, $teacher, $class, $section, $session)
	{
		$this->db->select('teacher_subjects.subject_id as id');
		$this->db->from('teacher_subjects');
		$this->db->join('staff', 'staff.id = teacher_subjects.fk_staff_id');
		$this->db->where('teacher_subjects.fk_staff_id', $teacher);
		$this->db->where('teacher_subjects.class_id', $class);
		$this->db->where('teacher_subjects.section_id', $section);
		$this->db->where('teacher_subjects.session_id', $session);
		$this->db->where('teacher_subjects.is_active', 'Yes');
		$this->db->where('staff.fk_branchID', $branchID);
		$query = $this->db->get();
		$result = $query->result_array();

		$subjectIDs = array_column($result, 'id');

		if (!empty($subjectIDs)) {
			return $subjectIDs;
		} else {
			return false;
		}
	}

	public function deleteassignedSubject($deletesubject, $session_id, $class_id, $section_id, $teacher_id)
	{
		$this->db->trans_start();
		$this->db->trans_strict(FALSE);

		foreach ($deletesubject as $subjectID) {
			$this->db->select('*');
			$this->db->from('teacher_subjects');
			$this->db->where('fk_staff_id', $teacher_id);
			$this->db->where('class_id', $class_id);
			$this->db->where('section_id', $section_id);
			$this->db->where('session_id', $session_id);
			$this->db->where('subject_id', $subjectID);
			$query = $this->db->get();
			$result = $query->num_rows();

			if ($result > 0) {
				$this->db->where('fk_staff_id', $teacher_id);
				$this->db->where('class_id', $class_id);
				$this->db->where('section_id', $section_id);
				$this->db->where('session_id', $session_id);
				$this->db->where('subject_id', $subjectID);
				$this->db->delete('teacher_subjects');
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

	public function getTotalWorkingdays($branchID)
	{
		$this->db->select('start_date,end_date,id as session_id');
		$this->db->from('academy_years');
		$this->db->where('status', 'Active');
		$this->db->where('fk_branchID', $branchID);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->row_array();
		} else {
			return false;
		}
	}

	public function gettotalNumberofholidays($branchID, $sessionID)
	{
		$this->db->select('start_date,end_date');
		$this->db->from('holidays');
		$this->db->where('session', $sessionID);
		$this->db->where('created_by', $branchID);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function getweekendofBranch($branchID, $sessionID)
	{
		$this->db->select('weekly_off');
		$this->db->from('settings');
		$this->db->where('session_id', $sessionID);
		$this->db->where('fk_branchId', $branchID);
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function getTotalPresent($studentID, $branchID, $start_date, $end_date)
	{
		$this->db->select('COUNT(student_attendences.id) as total_present');
		$this->db->from('student_attendences');
		$this->db->join('student_session', 'student_session.id = student_attendences.student_session_id');
		$this->db->where('student_attendences.attendence_type_id', '1');
		$this->db->where("student_attendences.date BETWEEN '$start_date' AND '$end_date'");
		$this->db->where('student_session.student_id', $studentID);
		$this->db->where('student_attendences.fk_branchID', $branchID);
		$query = $this->db->get();
		// echo $this->db->last_query();exit;

		$result = $query->num_rows();
		if ($result > 0) {
			return $query->row_array();
		} else {
			return false;
		}
	}

	public function getclasssubjects($last_class)
	{
		$this->db->select('subjects.name');
		$this->db->from('class_subjects');
		$this->db->join('subjects', 'subjects.id = class_subjects.subject_id');
		$this->db->where('class_subjects.class_id', $last_class);
		$query = $this->db->get();

		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function getTimeGroupDropdown($branchID)
	{
		$this->db->select('id as value, title as label, start_time_from,start_time_to,end_time_from,end_time_to');
		$this->db->from('timegroups');
		$this->db->where('fk_branchID', $branchID);
		$this->db->order_by('id', 'ASC');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}

	public function checkTimeSlotClash($branchID, $session_id, $teacher_id, $day, $time_from, $time_to)
	{
		$this->db->select('id');
		$this->db->from('time_table');
		$this->db->where('fk_branchID', $branchID);
		$this->db->where('session_id', $session_id);
		$this->db->where('teacher_id', $teacher_id);
		$this->db->where('day', $day);
		$this->db->group_start();
		$this->db->where("('$time_from' BETWEEN time_from AND time_to)");
		$this->db->or_where("('$time_to' BETWEEN time_from AND time_to)");
		$this->db->or_where("('$time_from' <= time_from AND '$time_to' >= time_to)");
		$this->db->group_end();
		$query = $this->db->get();
		$result = $query->num_rows();

		if ($result > 0) {
			return false;
		} else {
			return true;
		}
	}

	public function addWeeklyTimeTableData($branch_id, $session_id, $class_id, $section_id, $days, $array)
	{
		$this->db->trans_start();
		$this->db->trans_strict(FALSE);

		foreach ($array as $dt) {
			$data = array(
				'fk_branchID' => $branch_id,
				'class_id' => $class_id,
				'section_id' => $section_id,
				'subject_id' => $dt['subject_id'],
				'teacher_id' => $dt['teacher_id'],
				'day' => $days,
				'time_from' => $dt['time_from'],
				'time_to' => $dt['time_to'],
				'room_no' => $dt['room_no'],
				'session_id' => $session_id,
			);
			$this->db->insert('time_table', $data);
		}
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			return false;
		} else {
			$this->db->trans_commit();
			return true;
		}
	}
	public function gettimetablebyteacherid($branchID, $teacher_id)
	{
      $weekdays= ['sunday','monday','tuesday','wednesday','thursday','friday','saturday'];
	  $all_data= array();
      foreach($weekdays as $val)
		{
			$this->db->select('time_table.time_from,time_table.time_to,time_table.room_no,classes.class,sections.section,subjects.name,subjects.code,subjects.is_practical,subjects.is_theory');
			$this->db->from('time_table');
			$this->db->join('classes', 'classes.id = time_table.class_id');
			$this->db->join('sections', 'sections.id = time_table.section_id');
			$this->db->join('subjects', 'subjects.id = time_table.subject_id');
			$this->db->where('time_table.fk_branchID', $branchID);
			$this->db->where('time_table.teacher_id', $teacher_id);
			$this->db->where('day', $val);
			$this->db->order_by('time_from', 'ASC');
			$query = $this->db->get();
			//echo $this->db->last_query();
			$result = $query->num_rows();
			if ($result > 0) {
				$data = $query->result_array();
				$all_data[$val] = $data;
				//array_push($all_data,$data);
			}
		}
		return $all_data;
	}

	public function getNotesTableByBranch($branchID, $classID, $sectionID ,$perPage = NULL, $offset = NULL)
	{
		$this->db->select('n.*, CONCAT(s.name, " ", s.surname) AS teacher_name, sd.designation, sec.section, c.class, CONCAT(sub.name, " (", sub.code, ")") as subject');
		$this->db->from('notes n');
		$this->db->join('staff s', 's.id = n.fk_staffID', 'left');
		$this->db->join('staff_designation sd', 'sd.id = s.designation', 'left');
		$this->db->join('classes c', 'c.id = n.class_id');
		$this->db->join('sections sec', 'sec.id = n.section_id');
		$this->db->join('subjects sub', 'sub.id = n.sub_id');
		$this->db->where('n.fk_branchID', $branchID);
		$this->db->where('n.class_id', $classID);
		$this->db->where('n.section_id', $sectionID);
		if($perPage != NULL && $offset != NULL ){
			$this->db->limit($perPage, $offset);
		}

		$query = $this->db->get();
		return $query->result_array();
	}
	public function updateUnassignedSubject($arr,$student_id,$active_session)
	{
		$this->db->trans_start();
		$this->db->trans_strict(FALSE);
        $this->db->where('fk_student_id', $student_id);
        $this->db->where('active_session_id', $active_session);
	    $this->db->delete('student_subject_not_assigned');
		foreach ($arr as $val) {
			$data = array(
				'fk_student_id' => $student_id,
				'active_session_id' => $active_session,
				'subject_id' => $val['value'],
			);
			$this->db->insert('student_subject_not_assigned', $data);
		}
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			return false;
		} else {
			$this->db->trans_commit();
			return true;
		}
	}
	public function updateUnassignedSubjectErp($student_id,$active_session,$arr)
	{
		$this->db->trans_start();
		$this->db->trans_strict(FALSE);
        $this->db->where('fk_student_id', $student_id);
        $this->db->where('active_session_id', $active_session);
	    $this->db->delete('student_subject_not_assigned');
		foreach ($arr as $val) {
			$data = array(
				'fk_student_id' => $student_id,
				'active_session_id' => $active_session,
				'subject_id' => $val['value'],
			);
			$this->db->insert('student_subject_not_assigned', $data);
		}
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			return false;
		} else {
			$this->db->trans_commit();
			return true;
		}
	}
	public function removeUnassignedSubject($student_id,$active_session)
	{
		$this->db->trans_start();
		$this->db->trans_strict(FALSE);
        $this->db->where('fk_student_id', $student_id);
        $this->db->where('active_session_id', $active_session);
	    $this->db->delete('student_subject_not_assigned');
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			return false;
		} else {
			$this->db->trans_commit();
			return true;
		}
	}
	public function getcoscholastic($branchID)
	{
		$this->db->select('co_scholasticarea.id,co_scholasticarea.skill,scholastic_category.title,classes.class');
		$this->db->from('co_scholasticarea');
		$this->db->join('scholastic_category', 'scholastic_category.id = co_scholasticarea.scholastic_catid');
		$this->db->join('classes', 'classes.id = co_scholasticarea.fk_class_id');
		$this->db->where('co_scholasticarea.fk_branchID', $branchID);
		$query = $this->db->get();
		// echo $this->db->last_query();exit;
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function coscholasticCategoryDelete($id,$branchID)
	{
		$this->db->trans_start();
		$this->db->trans_strict(FALSE);
		/*
		   Effected Table List
		   --------------------------------------
		   1) scholastic_category
		   2) co_scholasticarea
		   3) coscholastic_marks
		*/
        $this->db->where('id', $id);
	    if($this->db->delete('scholastic_category'))
		{
				$this->db->select('id');
				$this->db->where('scholastic_catid',$id);
				$this->db->from('co_scholasticarea');
				$query = $this->db->get();
				$ids = array_column($query->result_array(), 'id');
				$this->db->where_in('fk_co_scholasticarea_id', $ids);
				if($this->db->delete('coscholastic_marks'))
				{
					 $this->db->where('scholastic_catid', $id);
			         $this->db->delete('co_scholasticarea');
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
	public function getscholasticCategoryByClassId($branchID,$class_id){

		$this->db->distinct();
	    $this->db->select('scholastic_category.title as label,scholastic_category.id as value');
		$this->db->from('scholastic_category');
		$this->db->join('co_scholasticarea', 'co_scholasticarea.scholastic_catid = scholastic_category.id');
		$this->db->where('co_scholasticarea.fk_class_id', $class_id);
		$this->db->where('co_scholasticarea.fk_branchID', $branchID);
		$query = $this->db->get();
		return $query->result_array();
		

	}
	public function getscholasticCategoryByClassIdExam($branchID,$class_id){

		$this->db->distinct();
	    $this->db->select('scholastic_category.*');
		$this->db->from('scholastic_category');
		$this->db->join('co_scholasticarea', 'co_scholasticarea.scholastic_catid = scholastic_category.id');
		$this->db->where('co_scholasticarea.fk_class_id', $class_id);
		$this->db->where('co_scholasticarea.fk_branchID', $branchID);
		$query = $this->db->get();
		return $query->result_array();
		

	}
	public function getsyllabusTable($class_id, $perPage, $offset)
	{
		$this->db->select('syllabus.*,subjects.name as subject_title');
		$this->db->from('syllabus');
		$this->db->join('subjects', 'subjects.id = syllabus.subject_id');
		$this->db->where('syllabus.class_id', $class_id);
		$this->db->limit($perPage, $offset);
		$query = $this->db->get();
		//echo $this->db->last_query();exit;
		return $query->result_array();
	}
}
