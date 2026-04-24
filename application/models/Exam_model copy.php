<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class Exam_model extends CI_Model
{
    function __construct()
    {
        $this->load->database();
        parent::__construct();
    }
    public function checkExistingExam($exam_type,$branchID,$active_session,$classes_id)
    {
        $this->db->select('exam_name.id');
        $this->db->from('exam_name');
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id');
        $this->db->where('exam_name.exam_type_id', $exam_type);
        $this->db->where('exam_name.session_id', $active_session);
        $this->db->where('exam_name.fk_branchID', $branchID);
        $this->db->where('exam_schedules.classes_id', $classes_id);
        //$this->db->where('exam_schedules.fk_section_id', $section_id);
        $query = $this->db->get();
        // echo $this->db->last_query();exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return true;
        } else {
            return false;
        }

    }
    public function scheduleExam($class_id, $exam_data, $schedule, $branchID, $session_id, $sections)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        if ($this->db->insert('exam_name', $exam_data)) {
            $insertedID = $this->db->insert_id();
            $sectionids = implode(",", $sections);
            foreach ($schedule as $key => $val) {
                if (isset($val['theory'])) {
                    $exam_schedules = array(
                        'session_id' => $session_id,
                        'exam_id' => $insertedID,
                        'fk_section_id' => $sectionids,
                        'classes_id' => $class_id,
                        'subjects_id' => $val['theory']['subject_id'],
                        'date_of_exam' => $val['theory']['date'],
                        'start_to' => $val['theory']['start_time'],
                        'end_from' => $val['theory']['end_time'],
                        'room_no' => $val['theory']['room_no'],
                        'full_marks' => $val['theory']['full_marks'],
                        'passing_marks' => $val['theory']['passing_marks'],
                        'is_active' => 'yes',
                    );
                    $this->db->insert('exam_schedules', $exam_schedules);
                }
                if (isset($val['practical'])) {
                    $exam_schedules = array(
                        'session_id' => $session_id,
                        'exam_id' => $insertedID,
                        'fk_section_id' => $sectionids,
                        'classes_id' => $class_id,
                        'subjects_id' => $val['practical']['subject_id'],
                        'date_of_exam' => $val['practical']['date'],
                        'start_to' => $val['practical']['start_time'],
                        'end_from' => $val['practical']['end_time'],
                        'room_no' => $val['practical']['room_no'],
                        'practical_full_marks' => $val['practical']['full_marks'],
                        'practical_pass_marks' => $val['practical']['passing_marks'],
                        'is_active' => 'yes',
                    );
                    $this->db->insert('exam_schedules', $exam_schedules);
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
    }
    public function addAssesment($insert_array, $assessment_data)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        if ($this->db->insert('assesment', $insert_array)) {
            $insertedID = $this->db->insert_id();
            foreach ($assessment_data as $key => $assesments) {
                $data = array(
                    'fk_assesment_id' => $insertedID,
                    'title' => $assesments['type'],
                    'max_marks' => $assesments['marks'],
                );
                $this->db->insert('assesment_type', $data);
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
    public function addAssesmentSubjectWise($insert_array, $skill_titles, $skills)
    {
        $skills_data = json_decode($skills, true);
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        if ($this->db->insert('assesment', $insert_array)) {
            $fk_assesment_id = $this->db->insert_id();
            foreach ($skill_titles as $subject_id => $language_title) {
                $data = array(
                    'fk_assesment_id' => $fk_assesment_id,
                    'subject_id' => $subject_id,
                    'language_title' => $language_title,
                );
                $this->db->insert('subject_assessment', $data);
                $insert_id = $this->db->insert_id();
                foreach ($skills_data as $key => $val) {
                    if ($subject_id == $val['sub_id']) {
                        $subjectAssessmentSkill = array(
                            'fk_subject_assessment_id' => $insert_id,
                            'skill' => $val['skill'],
                            'fk_subject_id' => $val['sub_id'],
                            'full_marks' => $val['marks'],
                        );
                        $this->db->insert('subject_assessment_skill', $subjectAssessmentSkill);
                    }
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
    }
    public function updatescheduleExam($id, $class_id, $exam_data, $schedule, $branchID, $session_id, $section_id)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $this->db->delete('exam_schedules', array('exam_id' => $id));
        if ($this->db->update('exam_name', $exam_data, array('id' => $id))) {
            $insertedID = $id;
            $sectionids = implode(",", $section_id);
            foreach ($schedule as $key => $val) {
                if (isset($val['theory'])) {
                    $exam_schedules = array(
                        'session_id' => $session_id,
                        'exam_id' => $insertedID,
                        'fk_section_id' => $sectionids,
                        'classes_id' => $class_id,
                        'subjects_id' => $val['theory']['subject_id'],
                        'date_of_exam' => $val['theory']['date'],
                        'start_to' => $val['theory']['start_time'],
                        'end_from' => $val['theory']['end_time'],
                        'room_no' => $val['theory']['room_no'],
                        'full_marks' => $val['theory']['full_marks'],
                        'passing_marks' => $val['theory']['passing_marks'],
                        'is_active' => 'yes',
                    );
                    $this->db->insert('exam_schedules', $exam_schedules);
                }
                if (isset($val['practical'])) {
                    $exam_schedules = array(
                        'session_id' => $session_id,
                        'exam_id' => $insertedID,
                        'fk_section_id' => $sectionids,
                        'classes_id' => $class_id,
                        'subjects_id' => $val['practical']['subject_id'],
                        'date_of_exam' => $val['practical']['date'],
                        'start_to' => $val['practical']['start_time'],
                        'end_from' => $val['practical']['end_time'],
                        'room_no' => $val['practical']['room_no'],
                        'practical_full_marks' => $val['practical']['full_marks'],
                        'practical_pass_marks' => $val['practical']['passing_marks'],
                        'is_active' => 'yes',
                    );
                    $this->db->insert('exam_schedules', $exam_schedules);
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
    }
    public function deleteexamdata($id)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $this->db->delete('exam_name', array('id' => $id));

        $this->db->delete('exam_schedules', array('exam_id' => $id));

        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return false;
        } else {
            $this->db->trans_commit();
            return true;
        }
    }

    public function getexambyIDsubject($subjectID, $examID, $class_id)
    {
        $today = date('Y-m-d');
        $this->db->select('exam_schedules.*,classes.class,subjects.name as subject,subjects.is_practical,subjects.is_theory,exam_name.name as exam,exam_name.Isassessment,assesment.assessment_type');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.subjects_id', $subjectID);
        $this->db->where('exam_schedules.exam_id', $examID);
        $this->db->where('exam_schedules.classes_id', $class_id);
        $this->db->where('DATE(exam_schedules.date_of_exam) <', $today);
        $this->db->join('exam_name', 'exam_name.id = exam_schedules.exam_id', 'left');
        $this->db->join('subjects', 'exam_schedules.subjects_id = subjects.id', 'left');
        $this->db->join('assesment', 'assesment.fk_exam_id = exam_name.id', 'left');
        $this->db->join('classes', 'exam_schedules.classes_id = classes.id', 'left');
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getexambyIDsubjectforApp($subjectID, $examID, $class_id)
    {
        $this->db->select('exam_schedules.*,classes.class,subjects.name as subject,exam_name.name as exam');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.subjects_id', $subjectID);
        $this->db->where('exam_schedules.exam_id', $examID);
        $this->db->where('exam_schedules.classes_id', $class_id);
        $this->db->where('exam_schedules.classes_id', $class_id);

        $this->db->join('subjects', 'exam_schedules.subjects_id = subjects.id', 'left');
        $this->db->join('classes', 'exam_schedules.classes_id = classes.id', 'left');
        $this->db->join('exam_name', 'exam_name.id = exam_schedules.exam_id', 'left');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getexamDetailByID($examID)
    {
        $this->db->select('exam_schedules.*,classes.class,subjects.name as subject,subjects.is_practical,subjects.is_theory,exam_name.name as exam,exam_name.instruction');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.exam_id', $examID);
        $this->db->join('subjects', 'exam_schedules.subjects_id = subjects.id', 'left');
        $this->db->join('classes', 'exam_schedules.classes_id = classes.id', 'left');
        $this->db->join('exam_name', 'exam_name.id = exam_schedules.exam_id', 'left');
        $query = $this->db->get();
        // echo $this->db->last_query();exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getexamDetail($examID)
    {
        $this->db->select('exam_name.*');
        $this->db->from('exam_name');
        $this->db->where('exam_name.id', $examID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getstudentlistbyclasssection($class_id, $section_id)
    {
        $this->db->select('students.*,classes.class,sections.section');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->where('student_session.section_id', $section_id);
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->where('student_session.class_id', $class_id);
        $query = $this->db->get();
        return $query->result_array();
    }

    public function getstudentlist($branchID, $section_id, $class_id, $subjectID, $examID, $teacher_id)
    {
        $this->db->select('student_session.id as student_session_id,students.id, students.roll_no, students.firstname, students.lastname,exam_type_marks.exam_marks as main_subject_marks,exam_type_marks.id as exam_type_marks_id ');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id and student_session.class_id = ' . $class_id . ' and student_session.section_id = ' . $section_id, 'inner');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('exam_type_marks', 'exam_type_marks.student_id = student_session.student_id and exam_type_marks.subject_id = ' . $subjectID . ' and exam_type_marks.fk_exam_id = ' . $examID, 'left');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.Profile_status', 'Completed');

        //bappa:: groupby error that's why commented ---|
        // $this->db->group_by('students.id', 'ASC');

        $query = $this->db->get();
        return $query->result_array();
    }


    /* ------------ BAPPA:: Separate model to fetch students from all sections ----------*/
    public function getstudentlistV2($branchID, $class_id, $subjectID, $examID, $teacher_id)
    {
        $this->db->select('student_session.id as student_session_id,students.id, students.roll_no, students.firstname, students.lastname,exam_type_marks.exam_marks as main_subject_marks,exam_type_marks.id as exam_type_marks_id ');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id and student_session.class_id = ' . $class_id, 'inner');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('exam_type_marks', 'exam_type_marks.student_id = student_session.student_id and exam_type_marks.subject_id = ' . $subjectID . ' and exam_type_marks.fk_exam_id = ' . $examID, 'left');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.Profile_status', 'Completed');

        //bappa:: groupby error that's why commented ---|
        // $this->db->group_by('students.id', 'ASC');

        $query = $this->db->get();
        return $query->result_array();
    }


    public function getstudentlistCoscholastic($branchID, $section_id, $class_id)
    {
        $this->db->select('student_session.id as student_session_id,students.id, students.roll_no, students.firstname, students.lastname');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id and student_session.class_id = ' . $class_id . ' and student_session.section_id = ' . $section_id, 'inner');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        //$this->db->join('coscholastic_marks', 'coscholastic_marks.fk_student_id = students.id and coscholastic_marks.fk_class_id = ' . $class_id . ' and coscholastic_marks.fk_session_id = ' . $section_id, 'left');    
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.Profile_status', 'Completed');
           $this->db->group_by('students.id', 'ASC');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getCoscholasticMarks($branchID, $section_id, $class_id, $student_id, $examID)
    {
        $this->db->select('coscholastic_marks.*');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id and student_session.class_id = ' . $class_id . ' and student_session.section_id = ' . $section_id, 'inner');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('coscholastic_marks', 'coscholastic_marks.fk_student_id = students.id and coscholastic_marks.fk_class_id = ' . $class_id . ' and coscholastic_marks.fk_session_id = ' . $section_id, 'left');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('coscholastic_marks.fk_exam_id', $examID);
        $this->db->where('students.id', $student_id);
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->group_by('students.id', 'ASC');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getCoscholasticMarksResult($branchID, $student_id, $exam_id, $cat_id)
    {
        $this->db->select('coscholastic_marks.*,co_scholasticarea.skill,scholastic_category.title as cat_title,gradecoscholastic.grade_title');
        $this->db->from('coscholastic_marks');
        $this->db->join('co_scholasticarea', 'co_scholasticarea.id = coscholastic_marks.fk_co_scholasticarea_id', 'left');
        $this->db->join('scholastic_category', 'scholastic_category.id = co_scholasticarea.scholastic_catid', 'left');
        $this->db->join('gradecoscholastic', 'gradecoscholastic.id = coscholastic_marks.marks_grade_id', 'left');
        $this->db->where('coscholastic_marks.fk_branchID', $branchID);
        $this->db->where('coscholastic_marks.fk_student_id', $student_id);
        $this->db->where('coscholastic_marks.fk_exam_id', $exam_id);
        $this->db->where('scholastic_category.id', $cat_id);
        $query = $this->db->get();
        //    echo $this->db->last_query(); exit;
        return $query->result_array();
    }

    public function getstudentlist_new($branchID, $section_id, $class_id, $subjectID, $examID, $teacher_id)
    {
        $this->db->select('student_session.id as student_session_id,students.id, students.roll_no, students.firstname, students.lastname');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id and student_session.class_id = ' . $class_id . ' and student_session.section_id = ' . $section_id, 'inner');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('exam_type_marks', 'exam_type_marks.student_id = student_session.student_id and exam_type_marks.subject_id = ' . $subjectID . '', 'left');
        $this->db->join('exam_name', 'exam_name.exam_type_id = exam_type_marks.fk_exam_type_id and exam_name.id = ' . $examID, 'left');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->group_by('students.roll_no', 'ASC');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function genratemarkExam($branchID, $exam_id, $class_id, $section_id, $student_id, $subject_type)
    {
        $this->db->select('exam_type_marks.exam_marks,exam_type_marks.PeriodicTest,exam_type_marks.Assessment,exam_type_marks.Enrichment,exam_type_marks.Portfolio, students.id as student_id,subjects.name,subjects.code');
        $this->db->from('exam_type_marks');
        $this->db->join('students', 'students.id = exam_type_marks.student_id');
        $this->db->join('exam_schedules', 'exam_schedules.id = exam_type_marks.exam_schedule_id');
        $this->db->join('subjects', 'subjects.id = exam_schedules.subjects_id');
        $this->db->where('subjects.subject_type', $subject_type);
        $this->db->where('exam_schedules.exam_id', $exam_id);
        $this->db->where('exam_schedules.classes_id', $class_id);
        $this->db->where('exam_schedules.fk_section_id', $section_id);
        $this->db->where('exam_type_marks.student_id', $student_id);
        $this->db->where('students.Profile_status', 'Completed');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function exam_schedules($branchID, $section_id, $class_id, $subjectID, $examID, $staffID)
    {
        $this->db->select('exam_schedules.date_of_exam');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.exam_id', $examID);
        $this->db->where('exam_schedules.classes_id', $class_id);
        $this->db->where('exam_schedules.fk_section_id', $section_id);
        $this->db->where('exam_schedules.subjects_id', $subjectID);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function exam_schedulesNew($branchID, $section_id, $class_id, $subjectID, $examID, $staffID)
    {
        $this->db->select('exam_schedules.date_of_exam');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.exam_id', $examID);
        $this->db->where('exam_schedules.classes_id', $class_id);
        $this->db->where('FIND_IN_SET(' . $section_id . ', exam_schedules.fk_section_id) >', 0);
        $this->db->where('exam_schedules.subjects_id', $subjectID);
        $query = $this->db->get();
        return $query->result_array();
    }

    /* -------- BAPPA:: new model to fetch all the exam schedule for all students in a class regardless of sections ----- */
    public function exam_schedulesNewV2($branchID, $class_id, $subjectID, $examID, $staffID)
    {
        $this->db->select('exam_schedules.date_of_exam');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.exam_id', $examID);
        $this->db->where('exam_schedules.classes_id', $class_id);
        $this->db->where('exam_schedules.subjects_id', $subjectID);
        $query = $this->db->get();
        return $query->result_array();
    }
    /* ------------------------------- */

    public function addmark($data, $branchID)
    {
        $scheduleID = $data['exam_schedule_id'];
        $student_id = $data['student_id'];
        $subject_id = $data['subject_id'];
        $examID = $data['fk_exam_type_id'];
        $this->db->select('*');
        $this->db->from('exam_type_marks');
        $this->db->where('exam_schedule_id', $scheduleID);
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('student_id', $student_id);
        $this->db->where('subject_id', $subject_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $row = $query->row();
            $condition = array("id" => $row->id);
            if ($this->db->update('exam_type_marks', $data, $condition)) {
                return true;
            } else {
                return false;
            }
        } else {
            $this->db->insert('exam_type_marks', $data);
            return true;
        }
    }
    public function getExamSettingTableData($where)
    {
        $this->db->select('*');
        $this->db->from('exam_settings');
        $this->db->where($where);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getExamdropdown($branchID, $class, $exam_type_id)
    {
        $this->db->select('exam_name.id as value,exam_name.name as label, exam_name.exam_type_id');
        $this->db->from('exam_name');
        $this->db->where('exam_name.fk_branchID', $branchID);
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id', 'left');
        $this->db->where('exam_schedules.classes_id', $class);
        $this->db->where('exam_name.exam_type_id', $exam_type_id);
        $this->db->group_by('exam_name.id');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function examdropdownInstraction($branchID, $exam_type_id)
    {
        $this->db->select('exam_name.id as value,exam_name.name as label');
        $this->db->from('exam_name');
        $this->db->where('exam_name.fk_branchID', $branchID);
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id', 'left');
        $this->db->where('exam_name.exam_type_id', $exam_type_id);
        $this->db->group_by('exam_name.name ');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function examdropdownexam_type($branchID)
    {
        $this->db->select('id as value,type_name as label');
        $this->db->from('exam_type');
        $this->db->where('fk_branchID', $branchID);
        $this->db->or_where('fk_branchID', 0);
        $query = $this->db->get();

        return $query->result_array();
    }
    public function getstudent($section_id, $class_id, $branchID)
    {
        $this->db->select('students.id');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->where('student_session.fk_createdby', $branchID);
        $this->db->where('student_session.section_id', $section_id);
        $this->db->where('student_session.class_id', $class_id);
        $this->db->where('students.Profile_status', 'Completed');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $ids = array_column($query->result_array(), 'id');
        } else {
            return false;
        }
    }
    public function searchstudentmarks($branchID, $offset, $perPage, $exam, $studentID, $totalmarks)
    {
        $query = $this->db->query(
            "
        SELECT
            CONCAT(students.firstname, ' ', students.lastname) as full_name, 
            IFNULL(SUM(exam_type_marks.exam_marks), 'Absent') as total_marks,
            students.id as id,
            students.roll_no as roll_no
        FROM
            students
        LEFT JOIN
            exam_type_marks
        ON
            students.id = exam_type_marks.student_id
        AND
            exam_type_marks.fk_exam_id = '" . $exam . "'
        AND
            exam_type_marks.fk_branchID = '" . $branchID . "'
        WHERE
            students.id IN (" . implode(",", $studentID) . ")
        GROUP BY
            students.id
        LIMIT " . $offset . ", " . $perPage
        );
        $result = $query->result_array();
        return $result;
    }


    public function searchstudentmarksNepal($branchID, $offset, $perPage, $exam, $studentID, $totalmarks)
    {
        $query = $this->db->query(
            "
        SELECT
            CONCAT(students.firstname, ' ', students.lastname) as full_name, students.father_name,
            IFNULL(SUM(exam_type_marks.exam_marks) + SUM(exam_type_marks.practical_marks), '---') as total_marks,
            students.id as id,
            students.roll_no as roll_no
        FROM
            students
        LEFT JOIN
            exam_type_marks
        ON
            students.id = exam_type_marks.student_id
        AND
            exam_type_marks.fk_exam_id = '" . $exam . "'
        AND
            exam_type_marks.fk_branchID = '" . $branchID . "'
        WHERE
            students.id IN (" . implode(",", $studentID) . ")
        GROUP BY
            students.id
        LIMIT " . $offset . ", " . $perPage
        );

        $result = $query->result_array();
        return $result;
    }
    public function getMarksStatusByExamStudent($exam_id, $student_id)
    {
        $this->db->select('s.name,s.is_practical,s.is_theory, etm.exam_marks as theory_marks, etm.practical_marks');
        $this->db->from('exam_schedules es');
        $this->db->join(
            'exam_type_marks etm',
            'etm.exam_schedule_id = es.id AND etm.subject_id = es.subjects_id AND etm.student_id = ' . $student_id,
            'left'
        );
        $this->db->join('subjects s', 's.id = es.subjects_id', 'inner');
        $this->db->where('es.exam_id', $exam_id);
        $this->db->group_by('es.subjects_id');
        $query = $this->db->get();
        $result = $query->result_array();
        return $result;
    }
    public function gettotalmark($exam, $branchID)
    {
        $this->db->select_sum('full_marks');
        $this->db->from('exam_schedules');
        $this->db->where('exam_id', $exam);
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            return $result['full_marks'];
        } else {
            return 0;
        }
    }
    public function gettotalmarkNew($exam, $section_id, $branchID)
    {
        $this->db->select_sum('full_marks');
        $this->db->from('exam_schedules');
        $this->db->where('exam_id', $exam);
        $this->db->where('fk_section_id', $section_id);
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            return $result['full_marks'];
        } else {
            return 0;
        }
    }

    public function gettotalmarkNewNepal($exam, $section_id, $branchID)
    {
        $this->db->select('(SUM(full_marks) + SUM(practical_full_marks)) AS full_marks');
        $this->db->from('exam_schedules');
        $this->db->where('exam_id', $exam);
        $this->db->where('fk_section_id', $section_id);
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            return $result['full_marks'];
        } else {
            return 0;
        }
    }

    public function gettotalmarkFinal($exam, $section_id, $branchID)
    {
        $this->db->select('(SUM(full_marks) + SUM(practical_full_marks)) AS full_marks');
        $this->db->from('exam_schedules');
        $this->db->where('exam_id', $exam);
        $this->db->where('FIND_IN_SET(' . $section_id . ', exam_schedules.fk_section_id) >', 0);
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            return $result['full_marks'];
        } else {
            return 0;
        }
    }
    public function getclass($class_id)
    {
        $this->db->select('class');
        $this->db->from('classes');
        $this->db->where('id', $class_id);
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            return $result['class'];
        } else {
            return 0;
        }
    }
    public function examtableList($branchID, $perPage, $offset)
    {
        $this->db->select('exam_name.*,classes.class,classes.id as class_id,academy_years.name as session,exam_type.type_name as exam_type');
        $this->db->from('exam_name');
        $this->db->where('exam_name.fk_branchID', $branchID);
        $this->db->join('exam_type', 'exam_type.id = exam_name.exam_type_id');
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id', 'left');
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id', 'left');
        $this->db->join('academy_years', 'academy_years.id = exam_schedules.session_id', 'left');
        $this->db->limit($perPage, $offset);
        $this->db->group_by('exam_name.id');
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getSectionByExamId($exam_id)
    {
        $this->db->select('sections.section');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.exam_id', $exam_id);
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id');
        $this->db->join('sections', 'sections.id = exam_schedules.fk_section_id');
        $this->db->join('academy_years', 'academy_years.id = exam_schedules.session_id');
        $this->db->group_by('exam_schedules.fk_section_id');
        $query = $this->db->get();
        return array_column($query->result_array(), 'section');
    }
    public function getSectionByExamIdNew($exam_id, $branchID)
    {
        $this->db->select('sections.section');
        $this->db->from('exam_schedules');
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id');
        $this->db->join('class_sections', 'class_sections.class_id = exam_schedules.classes_id', 'left');
        $this->db->join('academy_years', 'academy_years.id = exam_schedules.session_id');
        $this->db->join('sections', 'FIND_IN_SET(sections.id, exam_schedules.fk_section_id)', 'inner');
        $this->db->where('exam_schedules.exam_id', $exam_id);
        $this->db->where('classes.fk_branchID', $branchID);
        $this->db->group_by('sections.id');
        $query = $this->db->get();
        return array_column($query->result_array(), 'section');
    }
    public function getExamSchedule($exam_id)
    {
        $this->db->select('exam_schedules.*,classes.class,academy_years.name as session,subjects.name as subject');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.exam_id', $exam_id);
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id');
        $this->db->join('subjects', 'subjects.id = exam_schedules.subjects_id');
        $this->db->join('academy_years', 'academy_years.id = exam_schedules.session_id');
        $this->db->group_by('exam_schedules.subjects_id');
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getExamScheduleNew($exam_id, $number = NULL)
    {
        $this->db->select('exam_schedules.*,classes.class,academy_years.name as session,subjects.name as subject,subjects.is_practical,subjects.is_theory');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.exam_id', $exam_id);
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id');
        $this->db->join('subjects', 'subjects.id = exam_schedules.subjects_id');
        $this->db->join('academy_years', 'academy_years.id = exam_schedules.session_id');
        $this->db->group_by('exam_schedules.subjects_id');
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            $schedule =  $query->result_array();
            if ($number == null) {
                foreach ($schedule as $key => &$dt) {
                    if (isset($schedule[$key + 1])) {
                        if ($schedule[$key]['subjects_id'] == $schedule[$key + 1]['subjects_id']) {
                            if ((empty($schedule[$key]['practical_full_marks']) || $schedule[$key]['practical_full_marks'] == 0) && (empty($schedule[$key]['practical_pass_marks']) || $schedule[$key]['practical_pass_marks'] == 0)) {
                                $schedule[$key]['full_marks'] += $schedule[$key + 1]['practical_full_marks'];
                                $schedule[$key]['passing_marks'] += $schedule[$key + 1]['practical_pass_marks'];
                                unset($schedule[$key + 1]);
                            }
                        }
                    }
                    if ((empty($schedule[$key]['full_marks']) || $schedule[$key]['full_marks'] == 0) && (empty($schedule[$key]['passing_marks']) || $schedule[$key]['passing_marks'] == 0)) {
                        $schedule[$key]['full_marks'] = $schedule[$key]['practical_full_marks'];
                        $schedule[$key]['passing_marks'] = $schedule[$key]['practical_pass_marks'];
                    }
                }
            } else if ($number == 1) {
                foreach ($schedule as $key => &$dt) {
                    if (isset($schedule[$key + 1]) && $schedule[$key]['subjects_id'] == $schedule[$key + 1]['subjects_id'] && $dt['is_practical'] == 'yes' && $dt['is_theory'] == 'yes') {
                        $schedule[$key]['practical'] = [
                            'practical_full_marks' => $schedule[$key + 1]['practical_full_marks'],
                            'practical_pass_marks' => $schedule[$key + 1]['practical_pass_marks'],
                            'practical_exam_date' => $schedule[$key + 1]['date_of_exam'],
                            'practical_room_no' => $schedule[$key + 1]['room_no'],
                            'practical_start_time' => $schedule[$key + 1]['start_to'],
                            'practical_end_time' => $schedule[$key + 1]['end_from'],
                        ];
                        unset($schedule[$key + 1]);
                    }
                }
            }
            return $schedule;
        } else {
            return false;
        }
    }
    public function getExamSchedulesection($id)
    {
        $this->db->select('sections.id as value,sections.section as label');
        $this->db->from('exam_schedules');
        $this->db->join('sections', 'sections.id = exam_schedules.fk_section_id');
        $this->db->where('exam_schedules.exam_id', $id);
        $this->db->group_by('exam_schedules.fk_section_id');
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getExamSchedulesectionNew($exam_id, $branchID)
    {
        $this->db->select('sections.section as label, sections.id as value');
        $this->db->from('exam_schedules');
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id');
        $this->db->join('class_sections', 'class_sections.class_id = exam_schedules.classes_id', 'left');
        $this->db->join('academy_years', 'academy_years.id = exam_schedules.session_id');
        $this->db->join('sections', 'FIND_IN_SET(sections.id, exam_schedules.fk_section_id)');
        $this->db->where('exam_schedules.exam_id', $exam_id);
        $this->db->where('classes.fk_branchID', $branchID);
        $this->db->group_by('sections.id');
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getExamAssesment($examID)
    {
        $this->db->select('assesment.name as assesment_name,assesment.id as assesment_id,assesment.description');
        $this->db->from('assesment');
        $this->db->join('exam_name', 'exam_name.id = assesment.fk_exam_id');
        $this->db->where('exam_name.id', $examID);
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        $result = $query->row_array();

        if (!empty($result)) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getExamAssesmenttype($assessment_typeID)
    {
        $this->db->select('assesment_type.*,assesment_type.id as assesment_type_id');
        $this->db->from('assesment_type');
        $this->db->where('assesment_type.fk_assesment_id', $assessment_typeID);
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getsubjectAssesmenttype($assessment_typeID, $subjectID)
    {
        $this->db->select('subject_assessment.id as subject_assessment_id ,subject_assessment.language_title ,subject_assessment.fk_assesment_id as assesment_type_id,subject_assessment_skill.id,subject_assessment_skill.skill as title, subject_assessment_skill.full_marks as max_marks ');
        $this->db->from('subject_assessment');
        $this->db->join('subject_assessment_skill', 'subject_assessment_skill.fk_subject_assessment_id = subject_assessment.id');
        $this->db->where('subject_assessment.fk_assesment_id', $assessment_typeID);
        $this->db->where('subject_assessment.subject_id', $subjectID);
        $this->db->where('subject_assessment_skill.fk_subject_id', $subjectID);
        $query = $this->db->get();
        //echo $this->db->last_query();exit;
        $result = $query->row_array();
        if (!empty($result)) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getExamObservation($examID)
    {
        $this->db->select('observation.name as observation_name,observation.id as observation_id,observation.description');
        $this->db->from('observation');
        $this->db->join('exam_name', 'exam_name.observation_type = observation.id');
        $this->db->where('exam_name.id', $examID);
        $query = $this->db->get();
        $result = $query->row_array();

        if (!empty($result)) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getExamObservationtype($observationID)
    {
        $this->db->select('observation_type.title,observation_type.remarks,assign_observation.ful_marks,assign_observation.passing_marks');
        $this->db->from('assign_observation');
        $this->db->join('observation_type', 'observation_type.id = assign_observation.fk_obs_type_id');
        $this->db->where('assign_observation.fk_observation_id', $observationID);
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getExam($id, $branchID)
    {
        $this->db->select('*');
        $this->db->from('exam_name');
        $this->db->where('id', $id);
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getsection($section)
    {
        $this->db->select('section');
        $this->db->from('sections');
        $this->db->where('id', $section);

        $query = $this->db->get();
        $result = $query->row_array();

        if (!empty($result)) {
            return $result['section'];
        } else {
            return 0;
        }
    }

    public function getStudentMarksdetails($branchID, $exam, $studentID)
    {
        $this->db->select("exam_type_marks.*,exam_schedules.date_of_exam,student_session.id as student_session_id, exam_schedules.full_marks, exam_schedules.passing_marks, subjects.name as subject, CONCAT(students.firstname, ' ', students.lastname) as full_name, students.roll_no,
        IFNULL(CONCAT((exam_type_marks.exam_marks / exam_schedules.full_marks) * 100, '%'), 'N/A') as percentage,classes.class as class_name,sections.section, exam_name.name as exams_name");
        $this->db->from('exam_type_marks');
        $this->db->join('subjects', 'subjects.id = exam_type_marks.subject_id', 'left');
        $this->db->join('students', 'students.id = exam_type_marks.student_id', 'left');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->join('exam_schedules', 'exam_schedules.id = exam_type_marks.exam_schedule_id', 'left');
        $this->db->join('exam_name', 'exam_name.id = exam_schedules.exam_id');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('exam_type_marks.student_id', $studentID);
        $this->db->where('exam_type_marks.fk_exam_type_id', $exam);

        $query = $this->db->get();
        $result = $query->result_array();

        return $result;
    }
    public function getexamSceduleDetailsdetails($branchID, $exam, $studentID, $class, $section)
    {
        $this->db->select("exam_schedules.*,subjects.name as subject, subjects.subject_type");
        $this->db->from('exam_schedules');
        $this->db->join('subjects', 'subjects.id = exam_schedules.subjects_id');
        $this->db->where('exam_schedules.exam_id', $exam);
        $this->db->where('exam_schedules.classes_id', $class);
        $this->db->where('exam_schedules.fk_section_id', $section);
        $this->db->where('exam_schedules.date_of_exam <', date("Y-m-d"));
        $query = $this->db->get();
        $result = $query->result_array();
        return $result;
    }
    public function getexamSceduleDetailsdetailsNew($branchID, $exam, $studentID, $class, $section, $notAssignedSubjectids)
    {
        $this->db->select("exam_schedules.*,subjects.name as subject, subjects.subject_type");
        $this->db->from('exam_schedules');
        $this->db->join('subjects', 'subjects.id = exam_schedules.subjects_id');
        $this->db->where_not_in('subjects.id', $notAssignedSubjectids);
        $this->db->where('exam_schedules.exam_id', $exam);
        $this->db->where('exam_schedules.classes_id', $class);
        //    $this->db->where('FIND_IN_SET(' . $section . ', exam_schedules.fk_section_id) >', 0);
        $this->db->where('exam_schedules.date_of_exam <', date("Y-m-d"));
        $query = $this->db->get();
        $result = $query->result_array();
        return $result;
    }
    public function getAssesmentlist($branchID, $sessionID)
    {
        $this->db->select('assesment.*,classes.class,exam_type.exam_type,type_name');
        $this->db->from('assesment');
        $this->db->join('exam_name', 'exam_name.id = assesment.fk_exam_id');
        $this->db->join('exam_type', 'exam_type.id = exam_name.exam_type_id');
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id');
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id');
        $this->db->where('assesment.fk_branchID', $branchID);
        $this->db->where('exam_name.session_id', $sessionID);
        $this->db->group_by('assesment.id');

        $query = $this->db->get();
        $result = $query->result_array();
        if (!empty($result)) {
            return $result;
        } else {
            return 0;
        }
    }
    public function getObservationlist($branchID)
    {
        $this->db->select('*');
        $this->db->from('observation');
        $this->db->where('fk_branchID', $branchID);

        $query = $this->db->get();
        $result = $query->result_array();
        if (!empty($result)) {
            return $result;
        } else {
            return 0;
        }
    }
    public function deleteObservation($observation_id)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);

        $this->db->where('id', $observation_id);
        $this->db->delete('observation');

        $this->db->where('fk_observation_id', $observation_id);
        $this->db->delete('assign_observation');


        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return false;
        } else {
            $this->db->trans_commit();
            return true;
        }
    }
    public function getAssesmenttypelist($id)
    {
        $this->db->select('*');
        $this->db->from('assesment_type');
        $this->db->where('fk_assesment_id', $id);

        $query = $this->db->get();
        $result = $query->result_array();
        if (!empty($result)) {
            return $result;
        } else {
            return 0;
        }
    }
    public function getAssesmentDropDown($id)
    {
        $this->db->select('id as value ,title as label');
        $this->db->from('assesment_type');
        $this->db->where('fk_assesment_id', $id);
        $query = $this->db->get();
        return $result = $query->result_array();
    }

    public function getAssesmentbyID($id, $branchID)
    {
        $this->db->select('*');
        $this->db->from('assesment');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('id', $id);
        $query = $this->db->get();
        $result = $query->result_array();
        if (!empty($result)) {
            return $result;
        } else {
            return 0;
        }
    }
    public function assesmentDropdown($branchID)
    {
        $this->db->select('id as value,name as label');
        $this->db->from('assesment');
        $this->db->where('fk_branchID', $branchID);
        $query = $this->db->get();
        return $result = $query->result_array();
    }


    public function getAssignedObservation($id, $branchID)
    {
        $this->db->select('*');
        $this->db->from('assign_observation');
        $this->db->join('observation_type', 'observation_type.id = assign_observation.fk_obs_type_id');
        $this->db->join('observation', 'observation.id = assign_observation.fk_observation_id');
        $this->db->where('observation.fk_branchID', $branchID);
        $this->db->where('observation.id', $id);
        $query = $this->db->get();
        return $result = $query->result_array();
    }

    public function getSubjectsAccordingtoExamid($branchID, $examID, $classID)
    {
        $this->db->select('subjects.id as value,subjects.name as label');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.classes_id', $classID);
        $this->db->where('exam_schedules.exam_id', $examID);
        $this->db->join('subjects', 'exam_schedules.subjects_id = subjects.id', 'left');
        $this->db->group_by('exam_schedules.subjects_id ');
        $query = $this->db->get();
        $result = $query->num_rows();
        $array = [];
        if ($result > 0) {
            $array['key'] = 'Subjects';
            $array['data'] = $query->result_array();
            return $array;
        } else {
            return false;
        }
    }

    public function getSubjectsAccordingtoExamidNEW($branchID, $examID, $classID)
    {
        $this->db->select('subjects.id as value,subjects.name as label, subject_type');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.classes_id', $classID);
        $this->db->where('exam_schedules.exam_id', $examID);
        $this->db->join('subjects', 'exam_schedules.subjects_id = subjects.id', 'left');
        $this->db->group_by('exam_schedules.subjects_id ');
        $query = $this->db->get();
        $result = $query->num_rows();
        $array = [];
        if ($result > 0) {
            $array['key'] = 'Subjects';
            $array['data'] = $query->result_array();
            return $array;
        } else {
            return false;
        }
    }
    public function getExamSubject($branchID, $examID, $classID)
    {
        $this->db->select('subjects.id as subject_id,subjects.name as subject_name,subjects.subject_type');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.classes_id', $classID);
        $this->db->where('exam_schedules.exam_id', $examID);
        $this->db->join('subjects', 'exam_schedules.subjects_id = subjects.id', 'left');
        $this->db->group_by('exam_schedules.subjects_id ');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getTeacherSubjectsAccordingtoExamid($examID, $classID, $staffID)
    {
        $this->db->select('subjects.id as value,subjects.name as label');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.classes_id', $classID);
        $this->db->where('exam_schedules.exam_id', $examID);
        $this->db->join('subjects', 'exam_schedules.subjects_id = subjects.id', 'left');
        $this->db->join('teacher_subjects', 'teacher_subjects.subject_id = exam_schedules.subjects_id', 'left');
        $this->db->where('teacher_subjects.fk_staff_id', $staffID);
        $this->db->where('teacher_subjects.class_id', $classID);
        $this->db->group_by('exam_schedules.subjects_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        $array = [];
        if ($result > 0) {
            $array['key'] = 'Subjects';
            $array['data'] = $query->result_array();
            return $array;
        } else {
            return false;
        }
    }

    public function getAssesmentAccordingtoExamid($examID)
    {
        $array = [];
        $this->db->select('assesment.name as assesment_name,assesment.id as assesment_id');
        $this->db->from('assesment');
        $this->db->join('exam_name', 'exam_name.assessment_type = assesment.id');
        $this->db->where('exam_name.id', $examID);
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            $assesment = $query->result_array();
            $assesment_id = $assesment[0]['assesment_id'];
            $this->db->select('assesment_type.id as value,assesment_type.title as label');
            $this->db->from('assesment_type');
            $this->db->where('assesment_type.fk_assesment_id', $assesment_id);
            $query = $this->db->get();
            $results = $query->row_array();
            if (!empty($results)) {
                $array['key'] = 'Assesment(' . $assesment[0]['assesment_name'] . ')';
                $array['data'] = $query->result_array();
                return $array;
            } else {
                return false;
            }
        } else {
            return false;
        }
    }

    public function getObservationAccordingtoExamid($examID)
    {
        $array = [];
        $this->db->select('observation.name as observation_name,observation.id as observation_id');
        $this->db->from('observation');
        $this->db->join('exam_name', 'exam_name.observation_type = observation.id');
        $this->db->where('exam_name.id', $examID);
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            $observation = $query->result_array();
            $observation_id = $observation[0]['observation_id'];
            $this->db->select('observation_type.title as label,observation_type.id as value');
            $this->db->from('assign_observation');
            $this->db->join('observation_type', 'observation_type.id = assign_observation.fk_obs_type_id');
            $this->db->where('assign_observation.fk_observation_id', $observation_id);
            $query = $this->db->get();
            $results = $query->row_array();
            if (!empty($results)) {
                $array['key'] = 'Observation(' . $observation[0]['observation_name'] . ')';
                $array['data'] = $query->result_array();
                return $array;
            } else {
                return false;
            }
        } else {
            return false;
        }
    }
    public function getExamTypeBYExamId($exam_id)
    {
        $this->db->select('exam_name.exam_type_id,exam_type.exam_type');
        $this->db->join('exam_type', ' exam_type.id = exam_name.exam_type_id');
        $this->db->from('exam_name');
        $this->db->where('exam_name.id', $exam_id);
        $query = $this->db->get();
        $result = $query->result_array();
        return $result;
    }
    public function getExamType()
    {
        $this->db->select('exam_type.type_name, exam_type.id as exam_type_id');
        $this->db->from('exam_type');
        $query = $this->db->get();
        $result = $query->result_array();
        return $result;
    }

    public function getStudentExam($student_id, $sessionID, $branchID)
    {
        $today = date('Y-m-d');
        $this->db->select("exam_name.*,exam_type.type_name as exam_type");
        $this->db->from('exam_name');
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id');
        $this->db->join('exam_type', 'exam_type.id = exam_name.exam_type_id');
        $this->db->join('student_session', 'student_session.class_id = exam_schedules.classes_id');
        $this->db->where('student_session.student_id', $student_id);
        $this->db->where('exam_name.end_date >=', $today);
        $this->db->where('exam_name.fk_branchID =', $branchID);
        $this->db->where('exam_schedules.session_id', $sessionID);
        $this->db->where('exam_schedules.is_active', 'yes');
        $this->db->group_by('exam_schedules.exam_id');

        $query = $this->db->get();
        $result = $query->num_rows();
        return $query->result_array();
    }
    public function getPastStudentExam($student_id, $sessionID, $branchID)
    {
        $today = date('Y-m-d');
        $this->db->select("exam_name.*,exam_type.type_name as exam_type");
        $this->db->from('exam_name');
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id');
        $this->db->join('exam_type', 'exam_type.id = exam_name.exam_type_id');
        $this->db->join('student_session', 'student_session.class_id = exam_schedules.classes_id');
        $this->db->where('student_session.student_id', $student_id);
        $this->db->where('exam_name.end_date <=', $today);
        $this->db->where('exam_name.fk_branchID =', $branchID);
        $this->db->where('exam_schedules.session_id', $sessionID);
        $this->db->where('exam_schedules.is_active', 'yes');
        $this->db->group_by('exam_schedules.exam_id');
        $this->db->order_by('exam_schedules.exam_id', 'DESC');

        $query = $this->db->get();
        $result = $query->num_rows();
        return $query->result_array();
    }
    public function getStudentExamschedule($examID, $student_id)
    {

        $this->db->select("subjects.name as subject,exam_schedules.*");
        $this->db->from('exam_schedules');
        $this->db->where('student_session.student_id', $student_id);
        $this->db->where('exam_schedules.exam_id', $examID);
        $this->db->where('exam_schedules.is_active', 'yes');
        $this->db->join('student_session', 'student_session.class_id = exam_schedules.classes_id');
        $this->db->join('subjects', 'subjects.id = exam_schedules.subjects_id');
        $this->db->group_by('student_transport_routes.fk_student_id');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getexamAllStudentList($branchID, $exam_id, $class_id, $section_id)
    {
        $this->db->distinct();
        $this->db->select('students.id as student_id');
        $this->db->from('exam_type_marks');
        $this->db->join('students', 'students.id = exam_type_marks.student_id');
        $this->db->join('exam_schedules', 'exam_schedules.id = exam_type_marks.exam_schedule_id');
        $this->db->join('subjects', 'subjects.id = exam_schedules.subjects_id');
        $this->db->where('exam_schedules.exam_id', $exam_id);
        $this->db->where('exam_schedules.classes_id', $class_id);
        $this->db->where('exam_schedules.fk_section_id', $section_id);
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->group_by('students.id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getexamStudentMarks($branchID, $exam_id, $class_id, $subject_id, $student_id)
    {
        $this->db->select('exam_type_marks.exam_marks,exam_type_marks.practical_marks,exam_type_marks.student_id,exam_practical.fk_assement_type_id,exam_type_marks.id');
        $this->db->from('exam_type_marks');
        $this->db->join('exam_practical', 'exam_practical.fk_exam_type_marks_id = exam_type_marks.id', 'left');
        $this->db->where('exam_type_marks.fk_exam_id', $exam_id);
        $this->db->where('exam_type_marks.subject_id', $subject_id);
        $this->db->where('exam_type_marks.student_id', $student_id);
        // $this->db->group_by('exam_type_marks.student_id');
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        return $query->result_array();
    }


    public function getmainadinationmarks($branchID, $exam_id, $student_id, $subject_type)
    {
        $this->db->select('exam_type_marks.exam_marks as totaltheory,exam_type_marks.id as exam_type_marks_id,exam_type_marks.practical_marks');
        $this->db->from('exam_type_marks');
        $this->db->join('subjects', 'subjects.id = exam_type_marks.subject_id');
        $this->db->join('exam_practical', 'exam_practical.fk_exam_type_marks_id = exam_type_marks.id', 'left');
        $this->db->where('exam_type_marks.fk_exam_id', $exam_id);
        $this->db->where('subjects.subject_type', $subject_type);
        //$this->db->where('exam_type_marks.subject_id', $subject_id);
        $this->db->where('exam_type_marks.student_id', $student_id);
        $this->db->group_by('exam_type_marks.subject_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function assementMarks($fk_exam_type_marks_id)
    {
        $this->db->select('SUM(exam_practical.marks) as assessment_total');
        $this->db->from('exam_practical');
        $this->db->where('exam_practical.fk_exam_type_marks_id', $fk_exam_type_marks_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function ClassforAssignMarksSheetType($branchID)
    {
        $this->db->select('classes.id,assign_marksheet_class.marksheet_name,GROUP_CONCAT(classes.class) AS classes');
        $this->db->from('assign_marksheet_class');
        $this->db->where('assign_marksheet_class.fk_branch_id', $branchID);
        $this->db->join('classes', 'classes.id = assign_marksheet_class.fk_class_id');
        $this->db->group_by('assign_marksheet_class.id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function checkpresent($studentID, $date)
    {
        $this->db->select('student_attendences.attendence_type_id');
        $this->db->from('student_attendences');
        $this->db->where('student_attendences.student_session_id', $studentID);
        $this->db->where('student_attendences.date', $date);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getgrade($branchID)
    {
        $this->db->select('*');
        $this->db->from('exam_grade');
        $this->db->where('fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getpractical_marks($fk_exam_type_marks_id)
    {
        $this->db->select('marks');
        $this->db->from('exam_practical');
        $this->db->where('fk_exam_type_marks_id', $fk_exam_type_marks_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        return $query->result_array();
    }
    public function getsubject_assessment_marks($fk_exam_type_marks_id)
    {
        $this->db->select('marks');
        $this->db->from('subject_assessment_marks');
        $this->db->where('fk_exam_type_marks_id', $fk_exam_type_marks_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        return $query->result_array();
    }

    public function getpractical_marksforResult($fk_exam_type_marks_id)
    {
        $this->db->select('marks');
        $this->db->from('exam_practical');
        $this->db->where('fk_exam_type_marks_id', $fk_exam_type_marks_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function addexamMarks($marksData, $branchID)
    {
        $fk_assesment_id = $marksData['assessment_type'];
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $assesment_coloum = json_decode($marksData['assesment_coloum'], true);
        $marks = json_encode($marksData['data'], true);
        $marks_array = json_decode($marks, true);
        foreach ($marks_array as $key => $exam_mark) {
            $add_theory_exam_marks = array(
                'exam_schedule_id' => $exam_mark['exam_schedule_id'],
                'fk_branchID' => $branchID,
                'student_id' => $exam_mark['student_id'],
                'subject_id' => $exam_mark['subject_id'],
                'fk_exam_id' => $exam_mark['exam_id'],
                'exam_marks' => isset($exam_mark['main_marks']) ? $exam_mark['main_marks'] : '',
                'practical_marks' => (isset($exam_mark['practical_marks'])) ? $exam_mark['practical_marks'] : '',
                'fk_assesment_id' => $fk_assesment_id,
            );
            $this->db->select('id');
            $this->db->from('exam_type_marks');
            $this->db->where('fk_branchID', $branchID);
            $this->db->where('student_id', $exam_mark['student_id']);
            $this->db->where('subject_id', $exam_mark['subject_id']);
            $this->db->where('fk_exam_id', $exam_mark['exam_id']);
            $this->db->where('fk_assesment_id', $fk_assesment_id);
            $query = $this->db->get();
            $result = $query->num_rows();
            // echo $result;
            if ($result > 0) {
                $exam_type_marks = $query->result_array();
                $fk_exam_type_marks_id = $exam_type_marks[0]['id'];
                $this->db->where('exam_type_marks.id', $fk_exam_type_marks_id);
                if ($this->db->update('exam_type_marks', $add_theory_exam_marks)) {
                    foreach ($assesment_coloum as $assement_key => $assement_marks) {
                        $assement_id = $assement_marks['id'];
                        if (isset($exam_mark['assismentMarks_' . $assement_id])) {
                            $practical_marks = $exam_mark['assismentMarks_' . $assement_id];
                            $exam_practical_marks = array(
                                'marks' => $practical_marks
                            );
                            $this->db->where('exam_practical.fk_exam_type_marks_id', $fk_exam_type_marks_id);
                            $this->db->where('exam_practical.fk_assement_type_id', $assement_id);
                            $this->db->update('exam_practical', $exam_practical_marks);
                        }
                    }
                }
            } else {
                $exam_type_marks_id = $this->db->insert('exam_type_marks', $add_theory_exam_marks);
                $insert_id = $this->db->insert_id();
                foreach ($assesment_coloum as $assement_key => $assement_marks) {
                    $assement_id = $assement_marks['id'];
                    if (isset($exam_mark['assismentMarks_' . $assement_id])) {
                        $practical_marks = $exam_mark['assismentMarks_' . $assement_id];
                        $exam_practical_marks = array(
                            'fk_exam_type_marks_id' => $insert_id,
                            'fk_assement_type_id' => $assement_id,
                            'marks' => $practical_marks
                        );
                        $this->db->insert('exam_practical', $exam_practical_marks);
                    }
                }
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
    public function assignCoscholasticMarks($data, $exam_data, $branchID)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $exam_id = $exam_data['exam_id'];
        $class_id = $exam_data['class_id'];
        $section_id = $exam_data['section_id'];
        foreach ($data as $key => $CoscholasticMarks) {
            $student_id = $CoscholasticMarks['studentid'];
            unset($CoscholasticMarks['studentid']);
            foreach ($CoscholasticMarks  as $coscholastic_key => $mark) {
                $insert_array = array(
                    'fk_co_scholasticarea_id' => $coscholastic_key,
                    'fk_student_id' => $student_id,
                    'marks_grade_id' => $mark,
                    'fk_exam_id' => $exam_id,
                    'fk_class_id' => $class_id,
                    'fk_session_id' => $section_id,
                    'fk_branchID' => $branchID,
                );
                $this->db->select('id');
                $this->db->from('coscholastic_marks');
                $this->db->where('fk_branchID', $branchID);
                $this->db->where('fk_student_id', $student_id);
                $this->db->where('fk_co_scholasticarea_id', $coscholastic_key);
                $this->db->where('fk_exam_id', $exam_id);
                $query22 = $this->db->get();
                $dfdfdffd = $this->db->last_query();
                $exam_type_marks = $query22->result_array();

                $result = $query22->num_rows();
                if ($result == 1) {
                    $co_id = $exam_type_marks[0]['id'];
                    $this->db->where('id', $co_id);
                    $this->db->update('coscholastic_marks', $insert_array);
                } else {
                    $this->db->insert('coscholastic_marks', $insert_array);
                }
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
    public function addexamMarkssubjectwiseAssement($marksData, $branchID)
    {
        $fk_assesment_id = $marksData['assessment_type'];
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $assesment_coloum = json_decode($marksData['assesment_coloum'], true);
        $marks = json_encode($marksData['data'], true);
        $marks_array = json_decode($marks, true);
        foreach ($marks_array as $key => $exam_mark) {
            $add_theory_exam_marks = array(
                'exam_schedule_id' => $exam_mark['exam_schedule_id'],
                'fk_branchID' => $branchID,
                'student_id' => $exam_mark['student_id'],
                'subject_id' => $exam_mark['subject_id'],
                'fk_exam_id' => $exam_mark['exam_id'],
                'exam_marks' => isset($exam_mark['main_marks']) ? $exam_mark['main_marks'] : '',
                'practical_marks' => (isset($exam_mark['practical_marks'])) ? $exam_mark['practical_marks'] : '',
                'fk_assesment_id' => $fk_assesment_id,
            );
            $this->db->select('id');
            $this->db->from('exam_type_marks');
            $this->db->where('fk_branchID', $branchID);
            $this->db->where('student_id', $exam_mark['student_id']);
            $this->db->where('subject_id', $exam_mark['subject_id']);
            $this->db->where('fk_exam_id', $exam_mark['exam_id']);
            $this->db->where('fk_assesment_id', $fk_assesment_id);
            $query = $this->db->get();
            $result = $query->num_rows();
            // echo $result;
            if ($result > 0) {
                $exam_type_marks = $query->result_array();
                $fk_exam_type_marks_id = $exam_type_marks[0]['id'];
                $this->db->where('exam_type_marks.id', $fk_exam_type_marks_id);
                if ($this->db->update('exam_type_marks', $add_theory_exam_marks)) {
                    foreach ($assesment_coloum as $assement_key => $assement_marks) {
                        $assement_id = $assement_marks['id'];
                        if (isset($exam_mark['assismentMarks_' . $assement_id])) {
                            $practical_marks = $exam_mark['assismentMarks_' . $assement_id];
                            $exam_practical_marks = array(
                                'marks' => $practical_marks
                            );
                            $this->db->where('subject_assessment_marks.fk_exam_type_marks_id', $fk_exam_type_marks_id);
                            $this->db->where('subject_assessment_marks.subject_assessment_skill_id    ', $assement_id);
                            $this->db->update('subject_assessment_marks', $exam_practical_marks);
                        }
                    }
                }
            } else {
                $exam_type_marks_id = $this->db->insert('exam_type_marks', $add_theory_exam_marks);
                $insert_id = $this->db->insert_id();
                foreach ($assesment_coloum as $assement_key => $assement_marks) {
                    $assement_id = $assement_marks['id'];
                    if (isset($exam_mark['assismentMarks_' . $assement_id])) {
                        $practical_marks = $exam_mark['assismentMarks_' . $assement_id];
                        $exam_practical_marks = array(
                            'fk_exam_type_marks_id' => $insert_id,
                            'subject_assessment_skill_id' => $assement_id,
                            'marks' => $practical_marks
                        );
                        $this->db->insert('subject_assessment_marks', $exam_practical_marks);
                    }
                }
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
    public function addfinalexamMarks($marksData, $branchID)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $marks = json_encode($marksData['data'], true);
        $marks_array = json_decode($marks, true);
        foreach ($marks_array as $key => $exam_mark) {
            $add_theory_exam_marks = array(
                'exam_schedule_id' => $exam_mark['exam_schedule_id'],
                'fk_branchID' => $branchID,
                'student_id' => $exam_mark['student_id'],
                'subject_id' => $exam_mark['subject_id'],
                'fk_exam_id' => $exam_mark['exam_id'],
                'exam_marks' => isset($exam_mark['main_marks']) ? $exam_mark['main_marks'] : '',
                'practical_marks' => (isset($exam_mark['practical_marks'])) ? $exam_mark['practical_marks'] : ''
            );
            $this->db->select('id');
            $this->db->from('exam_type_marks');
            $this->db->where('fk_branchID', $branchID);
            $this->db->where('student_id', $exam_mark['student_id']);
            $this->db->where('subject_id', $exam_mark['subject_id']);
            $this->db->where('fk_exam_id', $exam_mark['exam_id']);
            $query = $this->db->get();
            $result = $query->num_rows();
            // echo $result;
            if ($result > 0) {
                $exam_type_marks = $query->result_array();
                $fk_exam_type_marks_id = $exam_type_marks[0]['id'];
                $this->db->where('exam_type_marks.id', $fk_exam_type_marks_id);
                $this->db->update('exam_type_marks', $add_theory_exam_marks);
            } else {
                $exam_type_marks_id = $this->db->insert('exam_type_marks', $add_theory_exam_marks);
                $insert_id = $this->db->insert_id();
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

    public function getExamDetails($branchID, $exam)
    {
        $today = date('Y-m-d');
        $this->db->select('exam_name.*,assesment.assessment_type,assesment.id as assessment_id');
        $this->db->from('exam_name');
        $this->db->join('assesment', 'assesment.fk_exam_id = exam_name.id', 'left');
        $this->db->where('exam_name.id', $exam);
        $this->db->where('exam_name.fk_branchID', $branchID);
        $this->db->where('exam_name.end_date <', $today);
        $query = $this->db->get();
        //echo $this->db->last_query();exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getstudentdatabyID($branchID, $studentID)
    {
        $this->db->select('students.id as student_id, CONCAT(students.firstname," ", students.lastname) as full_name,student_session.class_id,student_session.section_id,student_session.id as student_session_id');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->where('students.id', $studentID);
        $this->db->where('students.created_by', $branchID);
        $query = $this->db->get();
        return $query->result_array();
    }

    public function getstudentdatabyIDs($branchID, $studentID)
    {
        $this->db->select('students.id as student_id, CONCAT(students.firstname," ", students.lastname) as full_name,student_session.class_id,student_session.section_id,student_session.id as student_session_id,classes.*,students.*,sections.*,student_session.*');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->where('students.id', $studentID);
        $this->db->where('students.created_by', $branchID);
        $query = $this->db->get();
        return $query->result_array();
    }

    public function getExamAssesmentmarks($exam_type_id)
    {
        $this->db->select('assesment_type.*,exam_practical.marks');
        $this->db->from('assesment_type');
        $this->db->join('assesment', 'assesment.id = assesment_type.fk_assesment_id');
        $this->db->join('exam_practical', 'exam_practical.fk_assement_type_id = assesment_type.id', "left");
        $this->db->where('exam_practical.fk_exam_type_marks_id', $exam_type_id);
        $this->db->group_by('assesment.id');
        $query = $this->db->get();
        //echo $this->db->last_query();exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
        public function getSubjectAssessment($exam_type_id,$subjects_id,$exam_id)
    {
//         $this->db->select('subject_assessment.id ,subject_assessment.language_title,subject_assessment_skill.skill,subject_assessment_skill.full_marks,subject_assessment_skill.fk_subject_id,COALESCE(subject_assessment_marks.marks,0) as marks,subjects.name as subject_name,assesment.full_marks as assessment_full_marks');
//         
//$this->db->from('subject_assessment');
//         $this->db->join('assesment', 'assesment.id =subject_assessment.fk_assesment_id');
//         $this->db->join('subject_assessment_skill', 'subject_assessment_skill.fk_subject_assessment_id =subject_assessment.id');
//         $this->db->join('subjects', 'subjects.id =subject_assessment_skill.fk_subject_id');
//         $this->db->join('subject_assessment_marks', 'subject_assessment_marks.fk_exam_type_marks_id ='.$exam_type_id,'left'); 
//         $this->db->where('subject_assessment_skill.fk_subject_id', $subjects_id);
//         $this->db->where('subjects.subject_type', 'Main');
//         $this->db->where('assesment.fk_exam_id', $exam_id);
//         $this->db->group_by('subject_assessment_skill.id');
//         $query = $this->db->get();
//         $result = $query->num_rows();
//         if ($result>0) {
//             return $query->result_array();
//         } else {
//             return false;
//         }

/*
SELECT * FROM `subject_assessment` JOIN `subject_assessment_skill` ON `subject_assessment_skill`.`fk_subject_assessment_id` =`subject_assessment`.`id` INNER JOIN subject_assessment_marks ON subject_assessment_marks.subject_assessment_skill_id=subject_assessment_skill.id;




*/

        $this->db->select('subject_assessment.id ,subject_assessment.language_title,subject_assessment_skill.skill,subject_assessment_skill.full_marks,subject_assessment_skill.fk_subject_id,COALESCE(subject_assessment_marks.marks,0) as marks,subjects.name as subject_name,assesment.full_marks as assessment_full_marks');
        $this->db->from('subject_assessment');
        $this->db->join('subject_assessment_skill', 'subject_assessment_skill.fk_subject_assessment_id =subject_assessment.id');
        $this->db->join('subject_assessment_marks', 'subject_assessment_marks.subject_assessment_skill_id =subject_assessment_skill.id');
        $this->db->join('assesment', 'assesment.id =subject_assessment.fk_assesment_id');
        $this->db->join('subjects', 'subjects.id =subject_assessment_skill.fk_subject_id');
        $this->db->where('assesment.fk_exam_id', $exam_id);
        $this->db->where('subject_assessment_skill.fk_subject_id', $subjects_id);
        $this->db->group_by('subject_assessment_skill.id');
        $query = $this->db->get();
    //    echo $this->db->last_query(); exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }





    }
    public function getExamSubjectskillsmarks($exam_type_id)
    {
        $this->db->select('subject_assessment_skill.*,subject_assessment_marks.marks');
        $this->db->from('subject_assessment_skill');
        $this->db->join('assesment', 'assesment.id = subject_assessment_skill.fk_subject_assessment_id');
        $this->db->join('subject_assessment_marks', 'subject_assessment_marks.subject_assessment_skill_id = subject_assessment_skill.id', "left");
        $this->db->where('subject_assessment_marks.fk_exam_type_marks_id', $exam_type_id);
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        return $query->result_array();
    }

    public function getbranchData($branchID, $session_id)
    {
        $this->db->select('branch.*,fee_receipt_info.*,academy_years.name as session,academy_years.start_date,academy_years.end_date');
        $this->db->from('branch');
        $this->db->join('fee_receipt_info', 'fee_receipt_info.fk_branchID = branch.branch_id');
        $this->db->join('academy_years', 'academy_years.fk_branchID = branch.branch_id', 'left');
        $this->db->where('academy_years.status', 'Active');
        $this->db->where('branch.branch_id', $branchID);
        $this->db->where('academy_years.id', $session_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getpreviousExamid($exam_id, $session_id, $branchID, $studentID)
    {
        $this->db->select('exam_name.id as exam_id,exam_name.name');
        $this->db->from('exam_name');
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id');
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id');
        $this->db->join('student_session', 'student_session.class_id = classes.id');
        $this->db->where('student_session.student_id', $studentID);
        $this->db->where('exam_name.fk_branchID', $branchID);
        $this->db->where('exam_name.exam_type_id', 1);
        $this->db->where('exam_name.session_id', $session_id);
        $this->db->group_by('exam_name.id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getassement_hedings($exam_id, $classes_id, $subjects_id)
    {
        $this->db->select('assesment_type.id,assesment_type.title,assesment_type.max_marks');
        $this->db->from('assesment_type');
        $this->db->join('assesment', 'assesment.id = assesment_type.fk_assesment_id');
        $query = $this->db->get();
        return $query->result_array();
    }

    public function getcoscholasticListByCategoryId($CoScholastic_category_id, $class_id, $branchID)
    {
        $this->db->select('id,skill');
        $this->db->from('co_scholasticarea');
        $this->db->where('scholastic_catid', $CoScholastic_category_id);
        $this->db->where('fk_class_id', $class_id);
        $this->db->where('fk_branchID', $branchID);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getcoscholasticListByCategoryIdResult($CoScholastic_category_id, $branchID, $studentID)
    {
        // $this->db->select('id,skill');
        // $this->db->from('co_scholasticarea');
        // $this->db->where('scholastic_catid', $CoScholastic_category_id);
        // $this->db->where('fk_class_id', $class_id);
        // $this->db->where('fk_branchID', $branchID);
        // $query = $this->db->get();
        // return $query->result_array();
        $this->db->select('co_scholasticarea.id,co_scholasticarea.skill');
        $this->db->from('students');
        $this->db->where('students.id', $studentID);
        $this->db->where('co_scholasticarea.scholastic_catid', $CoScholastic_category_id);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('co_scholasticarea', 'co_scholasticarea.fk_class_id = student_session.class_id');
        $this->db->group_by('co_scholasticarea.id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->row_array();
        } else {
            return false;
        }
    }
    public function templeteDetails($studentId)
    {
        $this->db->select('template_details.*');
        $this->db->from('students');
        $this->db->where('students.id', $studentId);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('assign_templete', 'assign_templete.class_id = student_session.class_id');
        $this->db->join('template_details', 'template_details.fk_template_id = assign_templete.fk_template_id');
        $this->db->group_by('template_details.id');
        $query = $this->db->get();
        //    echo $this->db->last_query(); exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->row_array();
        } else {
            return false;
        }
    }
    public function assement_heading($assement_id)
    {

        $this->db->select('assesment_type.id,assesment_type.title,assesment_type.max_marks');
        $this->db->from('assesment_type');
        $this->db->where('fk_assesment_id', $assement_id);
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        return $query->result_array();
    }
}
