<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class ExamModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }
    public function checkExistingExam($exam_type, $branchID, $active_session, $classes_id)
    {
        $this->db->select('exam_name.id');
        $this->db->from('exam_name');
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id');
        $this->db->where('exam_name.exam_type_id', $exam_type);
        $this->db->where('exam_name.session_id', $active_session);
        $this->db->where('exam_name.fk_branchID', $branchID);
        $this->db->where('exam_schedules.classes_id', $classes_id);
        $query = $this->db->get();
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
                            'type' => $val['type'],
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
    public function cloneAssesmentExamWise($previous_exam_id, $insert_array)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $this->db->select('assesment.id as previous_assement_id');
        $this->db->from('assesment');
        $this->db->where('fk_exam_id', $previous_exam_id);
        $query = $this->db->get();
        $assesment_row = $query->num_rows();
        if ($assesment_row > 0) {
            $previousExamData = $query->result_array();
            $previous_assement_id = $previousExamData[0]['previous_assement_id'];
            if ($this->db->insert('assesment', $insert_array)) {
                $fk_assesment_id = $this->db->insert_id();
                $this->db->select('*');
                $this->db->from('assesment_type');
                $this->db->where('fk_assesment_id', $previous_assement_id);
                $query = $this->db->get();
                $assessment_row = $query->num_rows();
                if ($assessment_row > 0) {
                    $previousExamData = $query->result_array();
                }
                foreach ($previousExamData as $key => $assesments) {
                    $data = array(
                        'fk_assesment_id' => $fk_assesment_id,
                        'title' => $assesments['title'],
                        'max_marks' => $assesments['max_marks'],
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
    }
    public function  cloneAssesmentSubjectWise($previous_exam_id, $insert_array)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $this->db->select('assesment.id as previous_assement_id');
        $this->db->from('assesment');
        $this->db->where('fk_exam_id', $previous_exam_id);
        $query = $this->db->get();
        $assesment_row = $query->num_rows();
        if ($assesment_row > 0) {
            $previousExamData = $query->result_array();
            $previous_assement_id = $previousExamData[0]['previous_assement_id'];
            if ($this->db->insert('assesment', $insert_array)) {
                $fk_assesment_id = $this->db->insert_id();
                $this->db->select('*');
                $this->db->from('subject_assessment');
                $this->db->where('fk_assesment_id', $previous_assement_id);
                $query = $this->db->get();
                $subject_assessment_row = $query->num_rows();
                if ($subject_assessment_row > 0) {
                    $subject_assessment_data = $query->result_array();
                }
                foreach ($subject_assessment_data as $key => $val) {
                    $data = array(
                        'fk_assesment_id' => $fk_assesment_id,
                        'subject_id' => $val['subject_id'],
                        'language_title' => $val['language_title'],
                    );
                    $this->db->insert('subject_assessment', $data);
                    $insert_id = $this->db->insert_id();
                    $this->db->select('*');
                    $this->db->from('subject_assessment_skill');
                    $this->db->where('fk_subject_assessment_id', $val['id']);
                    $query = $this->db->get();
                    $subject_assessment_skill_row = $query->num_rows();
                    if ($subject_assessment_skill_row > 0) {
                        $subject_assessment_skill_data = $query->result_array();
                    }
                    foreach ($subject_assessment_skill_data as $key => $val) {
                        $data = array(
                            'fk_subject_assessment_id' => $insert_id,
                            'skill' => $val['skill'],
                            'fk_subject_id' => $val['fk_subject_id'],
                            'full_marks' => $val['full_marks'],
                            'type' => $val['type'],
                        );
                        $this->db->insert('subject_assessment_skill', $data);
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
        $this->db->select('exam_schedules.*,classes.class,subjects.name as subject,subjects.is_practical,subjects.is_theory,subjects.subject_type,exam_name.name as exam,exam_name.Isassessment,assesment.assessment_type');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.subjects_id', $subjectID);
        $this->db->where('exam_schedules.exam_id', $examID);
        $this->db->where('exam_schedules.classes_id', $class_id);
        //$this->db->where('DATE(exam_schedules.date_of_exam) <', $today);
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
        $this->db->where('exam_schedules.practical_full_marks', 0);
        $this->db->join('subjects', 'exam_schedules.subjects_id = subjects.id', 'left');
        $this->db->join('classes', 'exam_schedules.classes_id = classes.id', 'left');
        $this->db->join('exam_name', 'exam_name.id = exam_schedules.exam_id', 'left');
        $this->db->order_by('exam_schedules.sl_no', 'ASC');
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
        $this->db->select('exam_name.id,exam_name.instruction,exam_name.name,DATE_FORMAT(exam_name.start_date, "%d-%m-%Y") as start_date,DATE_FORMAT(exam_name.end_date, "%d-%m-%Y") as end_date');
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

    public function getstudentlistbyclasssection($class_id, $section_id, $exam_id, $room_no_show, $active_session, $subject_show)
    {
        if ($room_no_show == 'Yes') {
            $show_room_str = 'class_room.class_room';
        } else {
            $show_room_str = '';
        }
        $this->db->select('students.id as student_id,students.firstname,students.lastname,students.image,students.admission_no,students.roll_no,students.address,students.father_name,students.mother_name,classes.class,classes.id as class_id,sections.id as section_id,sections.section,students.created_by as fk_branchId,' . $show_room_str);
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        if ($room_no_show == 'Yes') {
            $this->db->join(
                'exam_class_room',
                'exam_class_room.class_id = student_session.class_id 
        AND exam_class_room.section_id = student_session.section_id 
        AND exam_class_room.exam_id = ' . $exam_id . '
        AND students.roll_no >= exam_class_room.rollno_from
        AND students.roll_no <= exam_class_room.rollno_to',
                'left'
            );
            $this->db->join('class_room', 'class_room.id = exam_class_room.class_room_id', 'left');
        }
        $this->db->where('student_session.section_id', $section_id);
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->where('students.is_active', 'yes');
        $this->db->where('student_session.class_id', $class_id);
        $this->db->order_by('students.firstname', 'ASC');
        $group_by_cols = array('students.id', 'students.firstname', 'students.lastname', 'students.image', 'students.admission_no', 'students.roll_no', 'students.address', 'students.father_name', 'students.mother_name', 'classes.class', 'classes.id', 'sections.id', 'sections.section', 'students.created_by');
        if ($room_no_show == 'Yes') {
            $group_by_cols[] = 'class_room.class_room';
        }
        $this->db->group_by($group_by_cols);
        $query = $this->db->get();
        $student_data = $query->result_array();
        if ($subject_show == 1) {
            $studentIds = array_map(function ($row) {
                return (int)$row['student_id'];
            }, $student_data);
            $studentIds = array_values(array_unique($studentIds));
            $notAssignedMap = [];
            if (!empty($studentIds)) {
                $this->db->select('fk_student_id,subject_id');
                $this->db->from('student_subject_not_assigned');
                $this->db->where_in('student_subject_not_assigned.fk_student_id', $studentIds);
                $this->db->where('student_subject_not_assigned.active_session_id', $active_session);
                $query = $this->db->get();
                $rows = $query->result_array();
                foreach ($rows as $row) {
                    $sid = (int)$row['fk_student_id'];
                    if (!isset($notAssignedMap[$sid])) {
                        $notAssignedMap[$sid] = [];
                    }
                    $notAssignedMap[$sid][] = (int)$row['subject_id'];
                }
            }
            $this->db->select('exam_schedules.*,classes.class,subjects.name as subject,subjects.is_practical,subjects.is_theory,exam_name.name as exam,exam_name.instruction');
            $this->db->from('exam_schedules');
            $this->db->where('exam_schedules.exam_id', $exam_id);
            $this->db->where('exam_schedules.practical_full_marks', 0);
            $this->db->join('subjects', 'exam_schedules.subjects_id = subjects.id');
            $this->db->join('classes', 'exam_schedules.classes_id = classes.id');
            $this->db->join('exam_name', 'exam_name.id = exam_schedules.exam_id');
            $this->db->order_by('exam_schedules.sl_no', 'ASC');
            $query = $this->db->get();
            $allSchedules = $query->result_array();
            foreach ($student_data as $key => $value) {
                $notAssignedSubjectids = isset($notAssignedMap[$value['student_id']]) ? $notAssignedMap[$value['student_id']] : [];
                if (!empty($notAssignedSubjectids)) {
                    $studentSchedules = array_filter($allSchedules, function ($row) use ($notAssignedSubjectids) {
                        return !in_array((int)$row['subjects_id'], $notAssignedSubjectids, true);
                    });
                } else {
                    $studentSchedules = $allSchedules;
                }
                $student_data[$key]['exam_schedules'] = array_values($studentSchedules);
            }
        }
        return $student_data;
    }
    public function getstudentlistbyclasssectionExamResult($branchID, $studentID, $class_id, $section_id, $examID, $session_id)
    {
        $all_total_assesment_marks = 0;
        $all_total_assesment_obtained_marks = 0;

        $this->db->select('students.id as student_id, CONCAT(students.firstname," ", students.lastname) as full_name,student_session.class_id,student_session.section_id,student_session.id as student_session_id,classes.id as class_db_id,classes.class');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->where('students.id', $studentID);
        $query = $this->db->get();
        $student_data = $query->result_array();


        $this->db->select('exam_schedules.id,exam_schedules.exam_id,exam_schedules.subjects_id,exam_schedules.sl_no,exam_schedules.is_main_additional,subjects.name as subject, subjects.subject_type,subjects.is_practical,subjects.is_theory,subjects.code as subject_code,assesment.assessment_type,assesment.id as assessment_id');
        $this->db->from('exam_schedules');
        $this->db->join('subjects', 'exam_schedules.subjects_id = subjects.id');
        $this->db->join('classes', 'exam_schedules.classes_id = classes.id');
        $this->db->join('exam_name', 'exam_name.id = exam_schedules.exam_id');
        $this->db->join('assesment', 'assesment.fk_exam_id = exam_schedules.exam_id', 'left');
        $this->db->join('student_subject_not_assigned ssna', 'ssna.subject_id = subjects.id AND ssna.fk_student_id = ' . $studentID . ' AND ssna.active_session_id = ' . $session_id, 'left');
        $this->db->where('exam_schedules.exam_id', $examID);
        $this->db->where('exam_schedules.classes_id', $class_id);
        $this->db->where('ssna.subject_id IS null', null, false);
        $this->db->order_by('exam_schedules.sl_no', 'ASC');
        $query = $this->db->get();
        $schedule = $query->result_array();




        //    print_r($schedule);exit;

        $subjectIds = array_map(function ($row) {
            return (int)$row['subjects_id'];
        }, $schedule);
        $subjectIds = array_values(array_unique($subjectIds));

        $subjectToEtm = [];
        $etmIds = [];
        if (!empty($subjectIds)) {
            $this->db->select(['exam_type_marks.id AS etm_id', 'exam_type_marks.exam_marks', 'exam_type_marks.practical_marks', 'exam_type_marks.subject_id', 'exam_type_marks.status', 'exam_type_marks.practical_attendance']);
            //exam_type_marks.exam_marks,exam_type_marks.practical_marks,exam_type_marks.student_id,exam_practical.fk_assement_type_id,exam_type_marks.id,exam_type_marks.status,exam_type_marks.practical_attendance

            $this->db->from('exam_type_marks');
            $this->db->where('exam_type_marks.fk_exam_id', $examID);
            $this->db->where('exam_type_marks.student_id', $studentID);
            $this->db->where_in('exam_type_marks.subject_id', $subjectIds);
            $etmRows = $this->db->get()->result_array();
            foreach ($etmRows as $r) {
                $sid = (int)$r['subject_id'];
                $subjectToEtm[$sid] = [
                    'etm_id' => (int)$r['etm_id'],
                    'exam_marks' => isset($r['exam_marks']) ? (float)$r['exam_marks'] : 0.0,
                    'practical_marks' => isset($r['practical_marks']) ? (float)$r['practical_marks'] : 0.0,
                    'status' => $r['status'],
                    'practical_attendance' => $r['practical_attendance'],
                ];
                $etmIds[] = (int)$r['etm_id'];
            }
        }

        $assTotals = [];
        if (!empty($etmIds)) {
            $this->db->select(['exam_practical.fk_exam_type_marks_id AS etm_id', 'SUM(exam_practical.marks) AS total_marks', 'SUM(assesment_type.max_marks) AS total_fullmarks']);
            $this->db->from('exam_practical');
            $this->db->join('assesment_type', 'assesment_type.id = exam_practical.fk_assement_type_id');
            $this->db->where_in('exam_practical.fk_exam_type_marks_id', $etmIds);
            $this->db->group_by('exam_practical.fk_exam_type_marks_id');
            $totalRows = $this->db->get()->result_array();
            foreach ($totalRows as $t) {
                $assTotals[(int)$t['etm_id']] = [
                    'total_marks' => (float)$t['total_marks'],
                    'total_fullmarks' => (float)$t['total_fullmarks'],
                ];
            }
        }

        foreach ($schedule as $key => $examSchedule) {

            $schedule[$key]['theory_subject_marks'] = 0;
            $schedule[$key]['practical_subject_marks'] = 0;
            $schedule[$key]['grade'] = '';

            $sid = (int)$examSchedule['subjects_id'];
            $etmInfo = isset($subjectToEtm[$sid]) ? $subjectToEtm[$sid] : null;
            if ($etmInfo) {
                $schedule[$key]['theroy_attendance'] = $etmInfo['status'];
                $schedule[$key]['practical_attendance'] = $etmInfo['practical_attendance'];
                $schedule[$key]['theory_subject_marks'] = isset($etmInfo['exam_marks']) ? (float)$etmInfo['exam_marks'] : 0.0;
                $schedule[$key]['practical_subject_marks'] = isset($etmInfo['practical_marks']) ? (float)$etmInfo['practical_marks'] : 0.0;
                $etmId = (int)$etmInfo['etm_id'];
                $tot = isset($assTotals[$etmId]) ? $assTotals[$etmId] : ['total_marks' => 0.0, 'total_fullmarks' => 0.0];
                $schedule[$key]['total_assessment_marks'] = (float)number_format($tot['total_marks'], 2, '.', '');
                $schedule[$key]['total_assessment_fullmarks'] = (float)$tot['total_fullmarks'];
                $all_total_assesment_marks += $schedule[$key]['total_assessment_fullmarks'];
                $all_total_assesment_obtained_marks += $schedule[$key]['total_assessment_marks'];
            }
        }

        // $this->db->select('scholastic_category.*');
        // $this->db->from('scholastic_category');
        // $this->db->join('co_scholasticarea', 'co_scholasticarea.scholastic_catid = scholastic_category.id');
        // $this->db->where('co_scholasticarea.fk_class_id', $class_id);
        // $this->db->where('co_scholasticarea.fk_branchID', $branchID);
        // $this->db->group_by("scholastic_category.id");
        // $query = $this->db->get();
        // $coscholastic_category=$query->result_array();
        // foreach ($coscholastic_category as $co_cat_key => $coscholastic_cat) {
        // $this->db->select('coscholastic_marks.*,co_scholasticarea.skill,scholastic_category.title as cat_title,gradecoscholastic.grade_title');
        // $this->db->from('coscholastic_marks');
        // $this->db->join('co_scholasticarea', 'co_scholasticarea.id = coscholastic_marks.fk_co_scholasticarea_id', 'left');
        // $this->db->join('scholastic_category', 'scholastic_category.id = co_scholasticarea.scholastic_catid', 'left');
        // $this->db->join('gradecoscholastic', 'gradecoscholastic.id = coscholastic_marks.marks_grade_id', 'left');
        // $this->db->where('coscholastic_marks.fk_branchID', $branchID);
        // $this->db->where('coscholastic_marks.fk_student_id', $studentID);
        // $this->db->where('coscholastic_marks.fk_exam_id', $examID);
        // $this->db->where('scholastic_category.id', $coscholastic_cat['id']);
        // $query = $this->db->get();
        // $coscholastic_category[$co_cat_key]['data']=$query->result_array();
        // }





        $result = array(
            'student_Data' => $student_data[0],
            'data' => $schedule,
            //'coscholastic_category'=>$coscholastic_category,
        );

        return $result;
    }
    public function getstudentlist($branchID, $section_id, $class_id, $subjectID, $examID, $teacher_id, $session_id)
    {
        $this->db->select('student_session.id as student_session_id,students.id, students.roll_no, students.firstname, students.lastname,students.admission_no,exam_type_marks.exam_marks as main_subject_marks,exam_type_marks.practical_marks as practical_subject_marks,exam_type_marks.id as exam_type_marks_id ,exam_type_marks.status,exam_type_marks.practical_attendance');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id and student_session.class_id = ' . $class_id . ' and student_session.section_id = ' . $section_id, 'inner');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('exam_type_marks', 'exam_type_marks.student_id = student_session.student_id and exam_type_marks.subject_id = ' . $subjectID . ' and exam_type_marks.fk_exam_id = ' . $examID, 'left');
        //$this->db->join('exam_schedules', 'exam_schedules.id = exam_type_marks.exam_schedule_id');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.is_active', 'yes');
        if ($session_id != '') {
            $this->db->where('student_session.session_id', $session_id);
        }
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->order_by('students.firstname', 'ASC');;
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        return $query->result_array();
    }


    public function getstudentlistCoscholastic($branchID, $section_id, $class_id, $session_id)
    {
        $this->db->select('student_session.id as student_session_id,students.id, students.roll_no, students.firstname, students.lastname');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id and student_session.class_id = ' . $class_id . ' and student_session.section_id = ' . $section_id, 'inner');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        //$this->db->join('coscholastic_marks', 'coscholastic_marks.fk_student_id = students.id and coscholastic_marks.fk_class_id = ' . $class_id . ' and coscholastic_marks.fk_session_id = ' . $section_id, 'left');    
        $this->db->where('students.created_by', $branchID);
        if ($session_id != '') {
            $this->db->where('student_session.session_id', $session_id);
        }
        $this->db->where('students.is_active', 'yes');
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->group_by('students.id');
        $this->db->order_by('students.firstname', 'ASC');;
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
        $this->db->where('students.is_active', 'yes');
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->order_by('students.firstname', 'ASC');;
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
        $this->db->where('students.is_active', 'yes');
        $this->db->order_by('students.firstname', 'ASC');;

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
        $this->db->where('students.is_active', 'yes');
        $this->db->order_by('students.firstname', 'ASC');;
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
    public function getExamdropdown($branchID, $class, $exam_type_id, $sessionID)
    {
        $this->db->distinct();
        $this->db->select('exam_name.id as value,exam_name.name as label, exam_name.exam_type_id');
        $this->db->from('exam_name');
        $this->db->where('exam_name.fk_branchID', $branchID);
        $this->db->where('exam_name.session_id', $sessionID);
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id', 'left');
        $this->db->where('exam_schedules.classes_id', $class);
        if ($exam_type_id != '') {
            $this->db->where('exam_name.exam_type_id', $exam_type_id);
        }
        $query = $this->db->get();
        return $query->result_array();
    }
    public function examGroupdropdown($branchID, $exam_id, $exam_type_id, $class_id)
    {
        $this->db->distinct();
        $this->db->select('exam_name.id as value,exam_name.name as label, exam_name.exam_type_id,exam_name.id as key');
        $this->db->from('exam_name');
        $this->db->where('exam_name.fk_branchID', $branchID);
        $this->db->where('exam_name.id!=', $exam_id);
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id');
        $this->db->where('exam_schedules.classes_id', $class_id);
        $this->db->where('exam_name.exam_type_id', $exam_type_id);
        $query = $this->db->get();
        //echo $this->db->last_query();exit;
        return $query->result_array();
    }
    public function getExamdropdownsuperadmin($branchID)
    {
        $this->db->distinct();
        $this->db->select('exam_name.id as value, CONCAT(exam_name.name, " - ", classes.class) as label');
        $this->db->from('exam_name');
        $this->db->where('exam_name.fk_branchID', $branchID);
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id', 'left');
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id', 'left');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function examdropdownInstraction($branchID, $exam_type_id)
    {
        $this->db->distinct();
        $this->db->select('exam_name.id as value, CONCAT(exam_name.name, " - ", classes.class) as label');
        $this->db->from('exam_name');
        $this->db->where('exam_name.fk_branchID', $branchID);
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id', 'left');
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id');
        $this->db->where('exam_name.exam_type_id', $exam_type_id);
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
    public function getstudent($section_id, $class_id, $branchID, $session_id)
    {
        $this->db->select('students.id');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->where('student_session.fk_createdby', $branchID);
        $this->db->where('student_session.section_id', $section_id);
        if ($session_id != '') {
            $this->db->where('student_session.session_id', $session_id);
        }
        $this->db->where('student_session.class_id', $class_id);
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->where('students.is_active', 'yes');
        $this->db->order_by('students.firstname', 'ASC');;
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
            IFnull(SUM(exam_type_marks.exam_marks), 'Absent') as total_marks,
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
            students.id, students.firstname, students.lastname, students.roll_no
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
            IFnull(SUM(exam_type_marks.exam_marks) + SUM(exam_type_marks.practical_marks), '---') as total_marks,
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
            students.id, students.firstname, students.lastname, students.father_name, students.roll_no
        LIMIT " . $offset . ", " . $perPage
        );

        $result = $query->result_array();
        return $result;
    }
    public function getstudentMarklistBulk($branchID, $exam, $studentID, $totalmarks)
    {
        $query = $this->db->query(
            "
        SELECT
            CONCAT(students.firstname, ' ', students.lastname) as full_name, students.father_name,
            IFnull(SUM(exam_type_marks.exam_marks) + SUM(exam_type_marks.practical_marks), '---') as total_marks,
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
            students.id, students.firstname, students.lastname, students.father_name, students.roll_no"

        );

        $result = $query->result_array();
        return $result;
    }
    public function getMarksStatusByExamStudent($exam_id, $student_id)
    {

        // $this->db->select('subject_id');
        // $this->db->from('student_subject_not_assigned');
        // $this->db->where('student_subject_not_assigned.fk_student_id', $student_id);
        // //$this->db->where('student_subject_not_assigned.active_session_id', $active_session);
        // $query = $this->db->get();
        // $result = $query->num_rows();
        // if ($result > 0) {
        //     $ids = array_column($query->result_array(), 'subject_id');
        // } else {
        //     $ids=[];
        // }
        //print_r($ids);exit;
        $this->db->select('s.name,s.is_practical,s.is_theory, etm.exam_marks as theory_marks, etm.practical_marks');
        $this->db->from('exam_schedules es');
        $this->db->join(
            'exam_type_marks etm',
            'etm.exam_schedule_id = es.id AND etm.subject_id = es.subjects_id AND etm.student_id = ' . $student_id,
            'left'
        );
        $this->db->join('subjects s', 's.id = es.subjects_id', 'inner');
        $this->db->where('es.exam_id', $exam_id);
        //$this->db->where_not_in('es.subjects_id', $ids);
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
    public function examtableList($branchID, $perPage, $offset, $sessionID)
    {
        //echo 133333; exit;
        $this->db->distinct();
        $this->db->select('exam_name.*,classes.class,classes.id as class_id,academy_years.name as session,exam_type.type_name as exam_type');
        $this->db->from('exam_name');
        $this->db->where('exam_name.fk_branchID', $branchID);
        $this->db->where('exam_name.session_id', $sessionID);
        $this->db->join('exam_type', 'exam_type.id = exam_name.exam_type_id', 'left');
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id', 'left');
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id');
        $this->db->join('academy_years', 'academy_years.id = exam_schedules.session_id', 'left');
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->result_array();
        if (!empty($result)) {
            return $result;
        } else {
            return false;
        }
    }

    public function getSectionByExamId($exam_id)
    {
        $this->db->distinct();
        $this->db->select('sections.section');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.exam_id', $exam_id);
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id');
        $this->db->join('sections', 'sections.id = exam_schedules.fk_section_id');
        $this->db->join('academy_years', 'academy_years.id = exam_schedules.session_id');
        $query = $this->db->get();
        return array_column($query->result_array(), 'section');
    }

    public function getSectionByExamIdNew($exam_id, $branchID)
    {
        $this->db->distinct();
        $this->db->select('sections.section');
        $this->db->from('exam_schedules');
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id');
        $this->db->join('class_sections', 'class_sections.class_id = exam_schedules.classes_id', 'left');
        $this->db->join('academy_years', 'academy_years.id = exam_schedules.session_id');
        $this->db->join('sections', 'FIND_IN_SET(sections.id, exam_schedules.fk_section_id)', 'inner');
        $this->db->where('exam_schedules.exam_id', $exam_id);
        $this->db->where('classes.fk_branchID', $branchID);
        $query = $this->db->get();
        return array_column($query->result_array(), 'section');
    }
    public function getExamSchedule($exam_id)
    {
        $this->db->distinct();
        $this->db->select('exam_schedules.*,classes.class,academy_years.name as session,subjects.name as subject');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.exam_id', $exam_id);
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id');
        $this->db->join('subjects', 'subjects.id = exam_schedules.subjects_id');
        $this->db->join('academy_years', 'academy_years.id = exam_schedules.session_id');
        $query = $this->db->get();
        $result = $query->result_array();
        if (!empty($result)) {
            return $result;
        } else {
            return false;
        }
    }

    public function getExamScheduleNew($exam_id, $number = null)
    {
        $this->db->distinct();
        $this->db->select('exam_schedules.*,classes.class,academy_years.name as session,subjects.name as subject,subjects.is_practical,subjects.is_theory,subjects.subject_type');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.exam_id', $exam_id);
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id');
        $this->db->join('subjects', 'subjects.id = exam_schedules.subjects_id');
        $this->db->join('academy_years', 'academy_years.id = exam_schedules.session_id');
        //$this->db->order_by('exam_schedules.room_no','ASC');
        $query = $this->db->get();
        $result = $query->result_array();
        //print_r($result);exit;
        if (!empty($result)) {
            $schedule =  $result;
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
        $this->db->group_by(array('exam_schedules.fk_section_id', 'sections.section'));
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
        $this->db->group_by(array('sections.id', 'sections.section'));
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
        IFnull(CONCAT((exam_type_marks.exam_marks / exam_schedules.full_marks) * 100, '%'), 'N/A') as percentage,classes.class as class_name,sections.section, exam_name.name as exams_name");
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
        //$this->db->where('exam_schedules.date_of_exam <', date("Y-m-d"));
        $query = $this->db->get();
        $result = $query->result_array();
        return $result;
    }
    public function getexamSceduleDetailsdetailsNew($branchID, $exam, $studentID, $class, $section, $notAssignedSubjectids)
    {
        $this->db->query("SET SESSION sql_mode=(SELECT REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY', ''));");
        $this->db->select("exam_schedules.*,COALESCE(exam_schedules.full_marks, 0)  as full_marks,subjects.name as subject, subjects.subject_type,subjects.is_practical,subjects.is_theory,subjects.code as subject_code");
        $this->db->from('exam_schedules');
        $this->db->join('subjects', 'subjects.id = exam_schedules.subjects_id');
        $this->db->where_not_in('subjects.id', $notAssignedSubjectids);
        $this->db->where('exam_schedules.exam_id', $exam);
        $this->db->where('exam_schedules.classes_id', $class);
        $this->db->group_by(array('exam_schedules.subjects_id', 'subjects.name', 'subjects.subject_type', 'subjects.is_practical', 'subjects.is_theory', 'subjects.code'));
        $this->db->order_by('exam_schedules.sl_no', 'ASC');
        $query = $this->db->get();
        $result = $query->result_array();
        return $result;
    }
    public function getPractical_full_marks($examSchedule)
    {
        $this->db->select("exam_schedules.practical_full_marks");
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.exam_id', $examSchedule['exam_id']);
        $this->db->where('exam_schedules.classes_id',  $examSchedule['classes_id']);
        $this->db->where('exam_schedules.subjects_id', $examSchedule['subjects_id']);
        $this->db->where('exam_schedules.practical_full_marks!=', 0);
        $query = $this->db->get();
        $row = $query->num_rows();
        if ($row > 0) {
            return  $query->row_array();
        } else {
            return false;
        }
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
        $this->db->group_by(array('assesment.id', 'classes.class', 'exam_type.exam_type', 'type_name'));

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
        $this->db->select("assesment_type.*,'Exam_wise' AS type");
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
        $this->db->group_by(array('subjects.id', 'subjects.name'));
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
        $this->db->group_by(array('subjects.id', 'subjects.name', 'subjects.subject_type'));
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
        $this->db->group_by(array('subjects.id', 'subjects.name', 'subjects.subject_type'));
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getTeacherSubjectsAccordingtoExamid($examID, $classID, $staffID, $section_id)
    {

        //if($section_id != null){
        $this->db->select('id');
        $this->db->from('class_teacher');
        $this->db->where('class_id', $classID);
        //$this->db->where('section_id', $section_id);
        $this->db->where('staff_id', $staffID);
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        $result = $query->num_rows();
        if ($result > 0) {
            $specific_subject = false;
        } else {
            $specific_subject = true;
        }
        //}

        $this->db->distinct();
        $this->db->select('subjects.id as value,subjects.name as label');
        $this->db->from('exam_schedules');
        $this->db->where('exam_schedules.classes_id', $classID);
        $this->db->where('exam_schedules.exam_id', $examID);
        $this->db->join('subjects', 'exam_schedules.subjects_id = subjects.id', 'left');
        $this->db->join('teacher_subjects', 'teacher_subjects.subject_id = exam_schedules.subjects_id', 'left');
        if ($specific_subject) {
            $this->db->where('teacher_subjects.fk_staff_id', $staffID);
        }
        $this->db->where('teacher_subjects.class_id', $classID);
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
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
        return $result = $query->result_array();
    }
    public function getExamType()
    {
        $this->db->select('exam_type.type_name, exam_type.id as exam_type_id');
        $this->db->from('exam_type');
        $query = $this->db->get();
        return $result = $query->result_array();
    }
    public function getExamTypeExamgroup($exam_id, $fk_branchID)
    {
        $this->db->distinct();
        $this->db->select('exam_type.type_name, exam_type.id as exam_type_id');
        $this->db->from('exam_name');
        $this->db->join('exam_type', 'exam_type.id = exam_name.exam_type_id');
        $this->db->where('exam_name.fk_branchID', $fk_branchID);
        $this->db->where('exam_type.id!=', 'exam_name.exam_type_id');
        $query = $this->db->get();
        //echo $this->db->last_query();exit;
        return $result = $query->result_array();
    }

    public function getStudentExam($student_id, $sessionID, $branchID)
    {
        $today = date('Y-m-d');
        $this->db->distinct();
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

        $query = $this->db->get();
        $result = $query->num_rows();
        return $query->result_array();
    }
    public function getPastStudentExam($student_id, $sessionID, $branchID)
    {
        $today = date('Y-m-d');
        $this->db->distinct();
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
        //$this->db->group_by('student_transport_routes.fk_student_id');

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
        //$this->db->group_by('students.id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getexamStudentMarks($branchID, $exam_id, $class_id, $subject_id, $section_id, $student_id)
    {
        $this->db->distinct();
        $this->db->select('exam_type_marks.exam_marks,exam_type_marks.practical_marks,exam_type_marks.student_id,exam_practical.fk_assement_type_id,exam_type_marks.id,exam_type_marks.status,exam_type_marks.practical_attendance');
        $this->db->from('exam_type_marks');
        $this->db->join('exam_practical', 'exam_practical.fk_exam_type_marks_id = exam_type_marks.id', 'left');
        //$this->db->join('student_exam_remarks', 'student_exam_remarks.fk_exam_id = exam_type_marks.fk_exam_id', 'left');
        $this->db->where('exam_type_marks.fk_exam_id', $exam_id);
        $this->db->where('exam_type_marks.subject_id', $subject_id);
        $this->db->where('exam_type_marks.student_id', $student_id);
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        $result = $query->result_array();

        $this->db->select('MAX(exam_type_marks.exam_marks) as highest_exam_marks, MAX(exam_type_marks.practical_marks) as highest_practical_marks');
        $this->db->from('exam_type_marks');
        $this->db->join('exam_schedules', 'exam_schedules.id = exam_type_marks.exam_schedule_id', 'inner');
        $this->db->where('exam_type_marks.fk_exam_id', $exam_id);
        $this->db->where('exam_type_marks.subject_id', $subject_id);
        $this->db->where('exam_schedules.classes_id', $class_id);
        $this->db->where('exam_type_marks.fk_branchID', $branchID);
        $maxQuery = $this->db->get();
        $maxRow = $maxQuery->row_array();

        if (!empty($result)) {
            $result[0]['highest_exam_marks'] = isset($maxRow['highest_exam_marks']) ? $maxRow['highest_exam_marks'] : null;
            $result[0]['highest_practical_marks'] = isset($maxRow['highest_practical_marks']) ? $maxRow['highest_practical_marks'] : null;
        }
        return $result;
    }
    public function getmainadinationmarks($branchID, $exam_id, $student_id, $subject_type)
    {
        $this->db->distinct();
        $this->db->select('exam_type_marks.exam_marks as totaltheory,exam_type_marks.id as exam_type_marks_id,exam_type_marks.practical_marks,exam_type_marks.subject_id');
        $this->db->from('exam_type_marks');
        $this->db->join('subjects', 'subjects.id = exam_type_marks.subject_id');
        $this->db->join('exam_practical', 'exam_practical.fk_exam_type_marks_id = exam_type_marks.id', 'left');
        $this->db->where('exam_type_marks.fk_exam_id', $exam_id);
        $this->db->where('subjects.subject_type', $subject_type);
        //$this->db->where('exam_type_marks.subject_id', $subject_id);
        $this->db->where('exam_type_marks.student_id', $student_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    // public function getmainadinationmarks($branchID, $exam_id, $student_id, $subject_type)
    // {
    //     $this->db->select('exam_type_marks.exam_marks as totaltheory,exam_type_marks.id as exam_type_marks_id,exam_type_marks.practical_marks');
    //     $this->db->from('exam_type_marks');
    //     $this->db->join('subjects', 'subjects.id = exam_type_marks.subject_id');
    //     $this->db->join('exam_practical', 'exam_practical.fk_exam_type_marks_id = exam_type_marks.id', 'left');
    //     $this->db->where('exam_type_marks.fk_exam_id', $exam_id);
    //     $this->db->where('subjects.subject_type', $subject_type);
    //     //$this->db->where('exam_type_marks.subject_id', $subject_id);
    //     $this->db->where('exam_type_marks.student_id', $student_id);
    //     $this->db->group_by('exam_type_marks.subject_id');
    //     $query = $this->db->get();
    //     $result = $query->num_rows();
    //     if ($result > 0) {
    //         return $query->result_array();
    //     } else {
    //         return false;
    //     }
    // }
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
        $this->db->group_by(array('classes.id', 'assign_marksheet_class.marksheet_name', 'assign_marksheet_class.id'));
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
        $this->db->select('marks,fk_assement_type_id as assement_id,status');
        $this->db->from('exam_practical');
        $this->db->where('fk_exam_type_marks_id', $fk_exam_type_marks_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        return $query->result_array();
    }
    public function getsubject_assessment_marks($fk_exam_type_marks_id)
    {
        $this->db->select('marks,subject_assessment_skill_id as assement_id,status');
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
        $fk_assesment_id = $marksData['assesment_type_id'];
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
                'exam_marks' => isset($exam_mark['main_marks']) ? ($exam_mark['main_marks'] == 'AB' ? 0 : $exam_mark['main_marks']) : '',
                'practical_marks' => (isset($exam_mark['practical_marks'])) ? $exam_mark['practical_marks'] : '',
                'fk_assesment_id' => $fk_assesment_id,
            );
            $this->db->select('id');
            $this->db->from('exam_type_marks');
            $this->db->where('fk_branchID', $branchID);
            $this->db->where('student_id', $exam_mark['student_id']);
            $this->db->where('subject_id', $exam_mark['subject_id']);
            $this->db->where('fk_exam_id', $exam_mark['exam_id']);
            //$this->db->where('fk_assesment_id', $fk_assesment_id);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                $exam_type_marks = $query->result_array();
                $fk_exam_type_marks_id = $exam_type_marks[0]['id'];
                $this->db->where('exam_type_marks.id', $fk_exam_type_marks_id);
                if ($this->db->update('exam_type_marks', $add_theory_exam_marks)) {
                    foreach ($assesment_coloum as $assement_key => $assement_marks) {
                        $assement_id = $assement_marks['id'];
                        if (isset($exam_mark['assismentMarks_' . $assement_id])) {
                            $practical_marks = $exam_mark['assismentMarks_' . $assement_id];
                            //echo $practical_marks; 
                            $exam_practical_marks = array(
                                'marks' => $practical_marks
                            );
                            $this->db->select('id');
                            $this->db->from('exam_practical');
                            $this->db->where('exam_practical.fk_exam_type_marks_id', $fk_exam_type_marks_id);
                            $this->db->where('exam_practical.fk_assement_type_id', $assement_id);
                            $query = $this->db->get();
                            $row_paractical = $query->num_rows();
                            //    echo $row_paractical; exit;
                            if ($row_paractical > 0) {
                                $this->db->where('exam_practical.fk_exam_type_marks_id', $fk_exam_type_marks_id);
                                $this->db->where('exam_practical.fk_assement_type_id', $assement_id);
                                $this->db->update('exam_practical', $exam_practical_marks);
                            } else {
                                $exam_practical_marks = array(
                                    'fk_exam_type_marks_id' => $fk_exam_type_marks_id,
                                    'fk_assement_type_id' => $assement_id,
                                    'marks' => $practical_marks
                                );
                                $this->db->insert('exam_practical', $exam_practical_marks);
                            }
                        }
                    }
                }
            } else {
                $this->db->insert('exam_type_marks', $add_theory_exam_marks);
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
        $fk_assesment_id = $marksData['assesment_type_id'];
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
            // echo "<pre>";
            // print_r($add_theory_exam_marks); exit;
            $this->db->select('id');
            $this->db->from('exam_type_marks');
            $this->db->where('fk_branchID', $branchID);
            $this->db->where('student_id', $exam_mark['student_id']);
            $this->db->where('subject_id', $exam_mark['subject_id']);
            $this->db->where('fk_exam_id', $exam_mark['exam_id']);
            $this->db->where('fk_assesment_id', $fk_assesment_id);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                //echo 11111111; exit;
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

                            $this->db->select('id');
                            $this->db->from('subject_assessment_marks');
                            $this->db->where('subject_assessment_marks.fk_exam_type_marks_id', $fk_exam_type_marks_id);
                            $this->db->where('subject_assessment_marks.subject_assessment_skill_id    ', $assement_id);
                            $query = $this->db->get();
                            $row_paractical = $query->num_rows();
                            //    echo $row_paractical; exit;
                            if ($row_paractical > 0) {
                                $this->db->where('subject_assessment_marks.fk_exam_type_marks_id', $fk_exam_type_marks_id);
                                $this->db->where('subject_assessment_marks.subject_assessment_skill_id    ', $assement_id);
                                $this->db->update('subject_assessment_marks', $exam_practical_marks);
                            } else {
                                $exam_practical_marks = array(
                                    'fk_exam_type_marks_id' => $fk_exam_type_marks_id,
                                    'subject_assessment_skill_id' => $assement_id,
                                    'marks' => $practical_marks
                                );
                                $this->db->insert('subject_assessment_marks', $exam_practical_marks);
                            }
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
    public function addexamMarkssubjectwiseAssementV2($marksData, $branchID)
    {
        $fk_assesment_id = (isset($marksData['assesment_type_id']) && $marksData['assesment_type_id'] !== '' && $marksData['assesment_type_id'] !== null)
            ? (int)$marksData['assesment_type_id']
            : 0;
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        //$marks = json_encode($marksData['data'], true);
        $marks_array = $marksData['data'];
        //print_r($marks_array); exit;
        foreach ($marks_array as $key => $exam_mark) {
            $assesment_coloum = (isset($exam_mark['assesment_coloum']) && is_array($exam_mark['assesment_coloum']))
                ? $exam_mark['assesment_coloum']
                : [];
            $add_theory_exam_marks = array(
                'exam_schedule_id' => $marksData['exam_schedule_id'],
                'fk_branchID' => $branchID,
                'student_id' => $exam_mark['student_id'],
                'subject_id' => $marksData['subject_id'],
                'fk_exam_id' => $marksData['exam_id'],
                'exam_marks' => isset($exam_mark['main_marks']) ? ($exam_mark['main_marks'] == 'AB' ? 0 : $exam_mark['main_marks']) : '',
                'status' => isset($exam_mark['main_marks']) && $exam_mark['main_marks'] == 'AB' ? 'Absent' : 'Present',
                'practical_marks' => isset($exam_mark['practical_marks']) ? ($exam_mark['practical_marks'] == 'AB' ? 0 : $exam_mark['practical_marks']) : '',
                'practical_attendance' => isset($exam_mark['practical_marks']) && $exam_mark['practical_marks'] == 'AB' ? 'Absent' : 'Present',
                'fk_assesment_id' => $fk_assesment_id,
            );
            //     echo "<pre>";
            //    print_r($add_theory_exam_marks); exit;
            $this->db->select('id');
            $this->db->from('exam_type_marks');
            $this->db->where('fk_branchID', $branchID);
            $this->db->where('student_id', $exam_mark['student_id']);
            $this->db->where('subject_id', $marksData['subject_id']);
            $this->db->where('fk_exam_id', $marksData['exam_id']);
            //$this->db->where('fk_assesment_id', $fk_assesment_id);
            $query = $this->db->get();
            //echo $this->db->last_query(); exit;
            $result = $query->num_rows();
            if ($result > 0) {
                //echo 11111111; exit;
                $exam_type_marks = $query->result_array();
                $fk_exam_type_marks_id = $exam_type_marks[0]['id'];
                $this->db->where('exam_type_marks.id', $fk_exam_type_marks_id);
                if ($this->db->update('exam_type_marks', $add_theory_exam_marks)) {
                    //echo 3333333333333333; exit;
                    foreach ($assesment_coloum as $assement_key => $assement_marks) {
                        $assement_id = $assement_marks['assement_id'];
                        if (isset($assement_marks['marks'])) {
                            $practical_marks = isset($assement_marks['marks']) ? ($assement_marks['marks'] === 'AB' ? 0 : $assement_marks['marks']) : 0;
                            $exam_practical_marks = array(
                                'marks' => $practical_marks,
                                'status' => isset($assement_marks['marks']) && $assement_marks['marks'] == 'AB' ? 'Absent' : 'Present',
                            );
                            $this->db->select('id');
                            $this->db->from('subject_assessment_marks');
                            $this->db->where('subject_assessment_marks.fk_exam_type_marks_id', $fk_exam_type_marks_id);
                            $this->db->where('subject_assessment_marks.subject_assessment_skill_id    ', $assement_id);
                            $query = $this->db->get();
                            //echo $this->db->last_query(); exit;
                            $row_paractical = $query->num_rows();
                            //    echo $row_paractical; exit;
                            if ($row_paractical > 0) {
                                $this->db->where('subject_assessment_marks.fk_exam_type_marks_id', $fk_exam_type_marks_id);
                                $this->db->where('subject_assessment_marks.subject_assessment_skill_id    ', $assement_id);
                                $this->db->update('subject_assessment_marks', $exam_practical_marks);
                            } else {
                                $exam_practical_marks = array(
                                    'fk_exam_type_marks_id' => $fk_exam_type_marks_id,
                                    'subject_assessment_skill_id' => $assement_id,
                                    'marks' => $practical_marks,
                                    'status' => isset($assement_marks['marks']) && $assement_marks['marks'] == 'AB' ? 'Absent' : 'Present',
                                );
                                $this->db->insert('subject_assessment_marks', $exam_practical_marks);
                            }
                        }
                    }
                }
            } else {
                //echo 2222222222222222222; exit;
                $this->db->insert('exam_type_marks', $add_theory_exam_marks);
                $insert_id = $this->db->insert_id();
                foreach ($assesment_coloum as $assement_key => $assement_marks) {
                    $assement_id = $assement_marks['assement_id'];
                    if (isset($assement_marks['marks'])) {
                        //$practical_marks = $assement_marks['marks'];
                        $practical_marks = isset($assement_marks['marks']) ? ($assement_marks['marks'] === 'AB' ? 0 : $assement_marks['marks']) : 0;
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


    public function addexamMarksV2($marksData, $branchID)
    {
        $fk_assesment_id = (isset($marksData['assesment_type_id']) && $marksData['assesment_type_id'] !== '' && $marksData['assesment_type_id'] !== null)
            ? $marksData['assesment_type_id']
            : 0;
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        //$assesment_coloum = $marksData['assesment_coloum'];
        //print_r($marksData); exit;
        $marks = json_encode($marksData['data'], true);
        $marks_array = json_decode($marks, true);
        //print_r($marks_array); exit;
        foreach ($marks_array as $key => $exam_mark) {
            $assesment_coloum = (isset($exam_mark['assesment_coloum']) && is_array($exam_mark['assesment_coloum']))
                ? $exam_mark['assesment_coloum']
                : [];

            $add_theory_exam_marks = array(
                'exam_schedule_id' => $marksData['exam_schedule_id'],
                'fk_branchID' => $branchID,
                'student_id' => $exam_mark['student_id'],
                'subject_id' => $marksData['subject_id'],
                'fk_exam_id' => $marksData['exam_id'],
                'exam_marks' => isset($exam_mark['main_marks']) ? ($exam_mark['main_marks'] == 'AB' ? 0 : $exam_mark['main_marks']) : '',
                'status' => isset($exam_mark['main_marks']) && $exam_mark['main_marks'] == 'AB' ? 'Absent' : 'Present',
                'practical_attendance' => isset($exam_mark['practical_marks']) && $exam_mark['practical_marks'] == 'AB' ? 'Absent' : 'Present',
                'practical_marks' => isset($exam_mark['practical_marks']) ? ($exam_mark['practical_marks'] == 'AB' ? 0 : $exam_mark['practical_marks']) : '',
                'fk_assesment_id' => $fk_assesment_id,
            );
            $this->db->select('id');
            $this->db->from('exam_type_marks');
            $this->db->where('fk_branchID', $branchID);
            $this->db->where('student_id', $exam_mark['student_id']);
            $this->db->where('subject_id', $marksData['subject_id']);
            $this->db->where('fk_exam_id', $marksData['exam_id']);
            //$this->db->where('fk_assesment_id', $fk_assesment_id);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                //echo 1111111111111111; exit;
                $exam_type_marks = $query->result_array();
                $fk_exam_type_marks_id = $exam_type_marks[0]['id'];
                $this->db->where('exam_type_marks.id', $fk_exam_type_marks_id);
                if ($this->db->update('exam_type_marks', $add_theory_exam_marks)) {
                    foreach ($assesment_coloum as $assement_key => $assement_marks) {
                        $assement_id = $assement_marks['assement_id'];
                        if (isset($assement_marks['marks'])) {
                            $practical_marks = isset($assement_marks['marks']) ? ($assement_marks['marks'] === 'AB' ? 0 : $assement_marks['marks']) : 0;
                            $exam_practical_marks = array(
                                'marks' => $practical_marks,
                                'status' => isset($assement_marks['marks']) && $assement_marks['marks'] == 'AB' ? 'Absent' : 'Present',
                            );
                            //print_r($exam_practical_marks);
                            $this->db->select('id');
                            $this->db->from('exam_practical');
                            $this->db->where('exam_practical.fk_exam_type_marks_id', $fk_exam_type_marks_id);
                            $this->db->where('exam_practical.fk_assement_type_id', $assement_id);
                            $query = $this->db->get();
                            $row_paractical = $query->num_rows();
                            //echo $row_paractical; exit;
                            if ($row_paractical > 0) {
                                $this->db->where('exam_practical.fk_exam_type_marks_id', $fk_exam_type_marks_id);
                                $this->db->where('exam_practical.fk_assement_type_id', $assement_id);
                                $this->db->update('exam_practical', $exam_practical_marks);
                            } else {
                                $exam_practical_marks = array(
                                    'fk_exam_type_marks_id' => $fk_exam_type_marks_id,
                                    'fk_assement_type_id' => $assement_id,
                                    'marks' => $practical_marks,
                                    'status' => isset($assement_marks['marks']) && $assement_marks['marks'] == 'AB' ? 'Absent' : 'Present',
                                );
                                //print_r($exam_practical_marks);
                                $this->db->insert('exam_practical', $exam_practical_marks);
                            }
                        }
                    }
                    //exit;
                }
            } else {
                //echo 22222; exit;
                $this->db->insert('exam_type_marks', $add_theory_exam_marks);
                $insert_id = $this->db->insert_id();
                foreach ($assesment_coloum as $assement_key => $assement_marks) {
                    $assement_id = $assement_marks['assement_id'];
                    if (isset($assement_marks['marks'])) {
                        $practical_marks = isset($assement_marks['marks']) ? ($assement_marks['marks'] === 'AB' ? 0 : $assement_marks['marks']) : 0;
                        $exam_practical_marks = array(
                            'fk_exam_type_marks_id' => $insert_id,
                            'fk_assement_type_id' => $assement_id,
                            'marks' => $practical_marks,
                            'status' => isset($assement_marks['marks']) && $assement_marks['marks'] == 'AB' ? 'Absent' : 'Present',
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
    public function addexamMarksMainSubject($marksData, $branchID)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        //$assesment_coloum = $marksData['assesment_coloum'];
        //print_r($assesment_coloum); exit;
        $marks = json_encode($marksData['data'], true);
        $marks_array = json_decode($marks, true);
        //print_r($marks_array); exit;
        foreach ($marks_array as $key => $exam_mark) {
            $add_theory_exam_marks = array(
                'exam_schedule_id' => $marksData['exam_schedule_id'],
                'fk_branchID' => $branchID,
                'student_id' => $exam_mark['student_id'],
                'subject_id' => $marksData['subject_id'],
                'fk_exam_id' => $marksData['exam_id'],
                'exam_marks' => isset($exam_mark['main_marks']) ? ($exam_mark['main_marks'] == 'AB' ? 0 : $exam_mark['main_marks']) : '',
                'status' => isset($exam_mark['main_marks']) && $exam_mark['main_marks'] == 'AB' ? 'Absent' : 'Present',
                'practical_attendance' => isset($exam_mark['practical_marks']) && $exam_mark['practical_marks'] == 'AB' ? 'Absent' : 'Present',
                'practical_marks' => isset($exam_mark['practical_marks']) ? ($exam_mark['practical_marks'] == 'AB' ? 0 : $exam_mark['practical_marks']) : '',
                'fk_assesment_id' =>  0
            );
            $this->db->select('id');
            $this->db->from('exam_type_marks');
            $this->db->where('fk_branchID', $branchID);
            $this->db->where('student_id', $exam_mark['student_id']);
            $this->db->where('subject_id', $marksData['subject_id']);
            $this->db->where('fk_exam_id', $marksData['exam_id']);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result >= 1) {
                //echo 1111111111111111; exit;
                $exam_type_marks = $query->result_array();
                $fk_exam_type_marks_id = $exam_type_marks[0]['id'];
                $this->db->where('exam_type_marks.id', $fk_exam_type_marks_id);
                $this->db->update('exam_type_marks', $add_theory_exam_marks);
            } else {
                $this->db->insert('exam_type_marks', $add_theory_exam_marks);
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
        //$this->db->where('exam_name.end_date <', $today);
        $query = $this->db->get();
        //echo $this->db->last_query();exit;
        $result = $query->num_rows();
        if ($result > 0) {
            //print_r($query->result_array());exit;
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
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->where('students.id', $studentID);
        $this->db->where('students.created_by', $branchID);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getstudentdatabyExams($branchID, $studentID)
    {
        $this->db->select('students.id as student_id, CONCAT(students.firstname," ", students.lastname) as full_name,students.admission_no,students.roll_no,students.image,student_session.class_id,student_session.section_id,student_session.id as student_session_id,classes.*,sections.*,students.aadhaar_number,students.father_name,students.mother_name,students.dob,students.blood_group');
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

    public function getExamAssesmentmarks($exam_type_id, $assement_id)
    {
        //echo $exam_type_id;exit;
        if ($assement_id) {
            $this->db->select('assesment_type.*,exam_practical.marks,exam_practical.status');
            $this->db->from('assesment_type');
            $this->db->join('assesment', 'assesment.id = assesment_type.fk_assesment_id');
            $this->db->join('exam_practical', 'exam_practical.fk_assement_type_id = assesment_type.id');
            $this->db->where('exam_practical.fk_exam_type_marks_id', $exam_type_id);
            //$this->db->where('assesment_type.id', $assement_id);
            //$this->db->group_by('assesment.id');
            $query = $this->db->get();
            //echo "<pre>";
            //echo $this->db->last_query();
            $result = $query->num_rows();
            if ($result > 0) {
                //print_r($query->result_array());exit;
                return $query->result_array();
            } else {
                return false;
            }
        } else {
            //echo "i am false";
            return false;
        }
    }
    public function getSubjectAssessment($student_id, $subjects_id, $exam_id)
    {
        $this->db->distinct();
        $this->db->select('subject_assessment.id ,subject_assessment.language_title,subject_assessment_skill.skill,subject_assessment_skill.full_marks,subject_assessment_skill.fk_subject_id,subject_assessment_skill.type as skill_type,COALESCE(subject_assessment_marks.marks,0) as marks,subjects.name as subject_name,assesment.full_marks as assessment_full_marks');
        $this->db->from('subject_assessment');
        $this->db->join('subject_assessment_skill', 'subject_assessment_skill.fk_subject_assessment_id =subject_assessment.id');
        $this->db->join('subject_assessment_marks', 'subject_assessment_marks.subject_assessment_skill_id =subject_assessment_skill.id');
        $this->db->join('exam_type_marks', 'exam_type_marks.id =subject_assessment_marks.fk_exam_type_marks_id');
        $this->db->join('assesment', 'assesment.id =subject_assessment.fk_assesment_id');
        $this->db->join('subjects', 'subjects.id =subject_assessment_skill.fk_subject_id');
        $this->db->where('assesment.fk_exam_id', $exam_id);
        $this->db->where('exam_type_marks.student_id', $student_id);
        $this->db->where('subject_assessment_skill.fk_subject_id', $subjects_id);
        $query = $this->db->get();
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
        //$this->db->where('academy_years.id', $session_id);
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        //$result = $query->num_rows();
        return $query->result_array();
    }
    public function getpreviousExamid($exam_id, $session_id, $branchID, $studentID)
    {
        $this->db->distinct();
        $this->db->select('exam_name.id as exam_id,exam_name.name');
        $this->db->from('exam_name');
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id');
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id');
        $this->db->join('student_session', 'student_session.class_id = classes.id');
        $this->db->where('student_session.student_id', $studentID);
        $this->db->where('exam_name.fk_branchID', $branchID);
        $this->db->where('exam_name.exam_type_id', 1);
        $this->db->where('exam_name.session_id', $session_id);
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
        //$this->db->join('assesment', 'exam_name.assessment_type = assesment_type.id');
        $this->db->where('assesment.fk_exam_id', $exam_id);
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        //print_r($query->result_array());exit;
        return $query->result_array();
    }
    // public function getassement_hedings($exam_id,$classes_id,$subjects_id)
    // {
    //     echo $exam_id;exit;
    //     $this->db->select('assesment_type.id,assesment_type.title,assesment_type.max_marks');
    //     $this->db->from('assesment_type');
    //     $this->db->join('assesment', 'assesment.id = assesment_type.fk_assesment_id');
    //     $query = $this->db->get();
    //     return $query->result_array();
    // }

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
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('co_scholasticarea', 'co_scholasticarea.fk_class_id = student_session.class_id');
        $this->db->group_by('co_scholasticarea.id');
        $query = $this->db->get();
        echo $this->db->last_query();
        exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->row_array();
        } else {
            return false;
        }
    }
    public function templeteDetails($studentId)
    {
        $this->db->distinct();
        $this->db->select('template_details.*,assign_templete.*');
        $this->db->from('students');
        $this->db->where('students.id', $studentId);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('assign_templete', 'assign_templete.class_id = student_session.class_id');
        $this->db->join('template_details', 'template_details.fk_template_id = assign_templete.fk_template_id');
        $query = $this->db->get();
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
    public function subject_assement_heading($assement_id)
    {

        $this->db->select('subject_assessment.id,subject_assessment.language_title as title');
        $this->db->from('subject_assessment');
        $this->db->where('fk_assesment_id', $assement_id);
        $query = $this->db->get();
        return $query->result_array();
    }

    public function templeteDetailsby_classid($class_id)
    {
        $this->db->distinct();
        $this->db->select('template_details.*');
        $this->db->from('template_details');
        $this->db->where('assign_templete.class_id', $class_id);
        //$this->db->join('student_session', 'student_session.student_id = students.id');
        //$this->db->join('assign_templete', 'assign_templete.fk_template_id = student_session.class_id');
        $this->db->join('template_details', 'template_details.fk_template_id = assign_templete.fk_template_id');

        $query = $this->db->get();
        //    echo $this->db->last_query(); exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->row_array();
        } else {
            return false;
        }
    }
    public function templeteDetails_branch($class_id)
    {
        $this->db->distinct();
        $this->db->select('template_details.*');
        $this->db->from('template_details');
        $this->db->join('marksheet_template', 'marksheet_template.id = template_details.fk_template_id');
        $this->db->join('assign_templete', 'assign_templete.fk_template_id = template_details.fk_template_id');
        $this->db->where('assign_templete.class_id', $class_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->row_array();
        } else {
            return false;
        }
    }
    public function studentExamRemarks($remarksData)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $this->db->select('id');
        $this->db->from('student_exam_remarks');
        $this->db->where('fk_student_id', $remarksData['fk_student_id']);
        $this->db->where('fk_exam_id', $remarksData['fk_exam_id']);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $examRemarksData = $query->result_array();
            $student_exam_remarks_id = $examRemarksData[0]['id'];
            $this->db->where('student_exam_remarks.id', $student_exam_remarks_id);
            $this->db->update('student_exam_remarks', $remarksData);
        } else {
            $this->db->insert('student_exam_remarks', $remarksData);
            $insert_id = $this->db->insert_id();
        }
        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return false;
        } else {
            $this->db->trans_commit();
            return true;
        }
    }
    public function addExamgroup($parent_exam_id, $child_exam_id, $class_id)
    {
        $child_arr = explode(',', $child_exam_id);
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        foreach ($child_arr as $child) {
            $data = array(
                'parent_exam_id' => $parent_exam_id,
                'child_exam_id' => $child,
                'fk_class_id' => $class_id,
            );
            $this->db->insert('exam_group', $data);
        }
        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return false;
        } else {
            $this->db->trans_commit();
            return true;
        }
    }
    public function getExamGrouplist($branchID)
    {
        $this->db->select('exam_group.*,classes.class,exam_name.name as parent_exam_title,child_exam.name as child_exam_title');
        $this->db->from('exam_group');
        $this->db->join('classes', 'classes.id=exam_group.fk_class_id');
        $this->db->join('exam_name', 'exam_name.id=exam_group.parent_exam_id');
        $this->db->join('exam_name as child_exam', 'child_exam.id=exam_group.child_exam_id');
        $this->db->where('exam_name.fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getExamGroup($exam_id)
    {

        $this->db->select('*');
        $this->db->from('exam_group');
        $this->db->where('exam_group.parent_exam_id', $exam_id);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getClassTeacherClassList($staffID, $branchID)
    {
        $this->db->distinct();
        $this->db->select('classes.id as value, classes.class as label');
        $this->db->from('classes');
        $this->db->join('class_teacher', 'class_teacher.class_id=classes.id');
        $this->db->where('class_teacher.staff_id', $staffID);
        $this->db->where('classes.fk_branchID', $branchID);
        $query = $this->db->get();
        //    echo $this->db->last_query(); exit;
        return $query->result_array();
    }
    public function getstudentListRemarks($section_id, $class_id, $exam_id, $branchID)
    {
        $this->db->distinct();
        $this->db->select('students.firstname,students.lastname,students.roll_no,students.roll_no,students.id as student_id, student_exam_remarks.*');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id=students.id');
        $this->db->join('student_exam_remarks', 'student_exam_remarks.fk_student_id=students.id AND student_exam_remarks.fk_exam_id = ' . $exam_id, 'left');
        $this->db->where('student_session.section_id', $section_id);
        $this->db->where('student_session.class_id', $class_id);
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.is_active', 'yes');

        $this->db->order_by('students.firstname', 'asc');
        $query = $this->db->get();
        return $query->result_array();
    }
    /*----------------Temp function-----------------------*/
    public function getStudentListExamMarks($exam_id, $subject_id, $exam_date)
    {
        $this->db->select('exam_type_marks.id as exam_type_marks_id,exam_type_marks.student_id,subjects.name as subject_name,classes.class as class_name,student_session.id as student_session_id');
        $this->db->from('exam_type_marks');
        $this->db->join('subjects', 'subjects.id=exam_type_marks.subject_id');
        $this->db->join('exam_schedules', 'exam_schedules.id=exam_type_marks.exam_schedule_id');
        $this->db->join('classes', 'classes.id=exam_schedules.classes_id');
        $this->db->join('student_session', 'student_session.student_id=exam_type_marks.student_id');
        $this->db->where('exam_type_marks.subject_id', $subject_id);
        $this->db->where('exam_type_marks.fk_exam_id', $exam_id);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function UpdateStudentExamParesent($exam_type_marks_id)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $this->db->select('exam_practical.id,exam_practical.fk_exam_type_marks_id');
        $this->db->from('exam_practical');
        $this->db->where('exam_practical.fk_exam_type_marks_id', $exam_type_marks_id);
        $this->db->where('exam_practical.marks', 0);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $exam_type_marks_data = $query->result_array();
            foreach ($exam_type_marks_data as $key => $value) {
                $exam_practical_id = $value['id'];
                $this->db->where('exam_practical.id', $exam_practical_id);
                $this->db->update('exam_practical', array('status' => 'Absent'));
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
    public function updateExamSetting($insert_array)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $this->db->select('id');
        $this->db->from('exam_settings');
        $this->db->where('class_id', $insert_array['class_id']);
        $this->db->where('section_id', $insert_array['section_id']);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $exam_settingsData = $query->result_array();
            $student_exam_remarks_id = $exam_settingsData[0]['id'];
            $this->db->where('exam_settings.id', $student_exam_remarks_id);
            $this->db->update('exam_settings', $insert_array);
        } else {
            $this->db->insert('exam_settings', $insert_array);
        }
        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return false;
        } else {
            $this->db->trans_commit();
            return true;
        }
    }

    // Aggregates theory and assessment marks for a given subject type
    public function getExamTotalsByType($branchID, $exam_id, $student_id, $subject_type)
    {
        $totals = array(
            'theory' => 0.0,
            'assessment' => 0.0,
            'total' => 0.0,
        );

        $records = $this->getmainadinationmarks($branchID, $exam_id, $student_id, $subject_type);
        if (!$records) {
            return $totals;
        }

        foreach ($records as $record) {
            $totals['theory'] += (float)(isset($record['totaltheory']) ? $record['totaltheory'] : 0);
            $assessment = $this->assementMarks($record['exam_type_marks_id']);
            if (!empty($assessment) && isset($assessment[0]['assessment_total'])) {
                $totals['assessment'] += (float)$assessment[0]['assessment_total'];
            }
        }

        $totals['total'] = $totals['theory'] + $totals['assessment'];
        return $totals;
    }

    public function getTotalsForSubjectType($branchID, $exam_id, $student_id, $subject_type)
    {
        return $this->getExamTotalsByType($branchID, $exam_id, $student_id, $subject_type);
    }
    public function assignClassRoom($room_data, $class_id, $exam_id, $branchID)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        foreach ($room_data as $key => $value) {
            $this->db->delete('exam_class_room', array('class_id' => $class_id, 'exam_id' => $exam_id, 'section_id' => $value['section_id'],));
        }
        foreach ($room_data as $key => $value) {
            $insert_array = array(
                'class_room_id' => $value['room_no'],
                'exam_id' => $exam_id,
                'rollno_from' => $value['start_no'],
                'rollno_to' => $value['end_no'],
                'class_id' => $class_id,
                'section_id' => $value['section_id'],
                'fk_branchID' => $branchID,
            );
            $this->db->insert('exam_class_room', $insert_array);
        }
        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return false;
        } else {
            $this->db->trans_commit();
            return true;
        }
    }
    public function getClassRoomdata($branchID, $class_id, $exam_id)
    {
        $this->db->distinct();
        $this->db->select('exam_class_room.section_id as id,exam_class_room.class_id,exam_class_room.section_id,classes.class,sections.section,exam_class_room.exam_id,exam_name.name as exam_name,exam_name.start_date,exam_name.end_date');
        $this->db->from('exam_class_room');
        $this->db->join('classes', 'classes.id=exam_class_room.class_id');
        $this->db->join('sections', 'sections.id=exam_class_room.section_id');
        $this->db->join('exam_name', 'exam_name.id=exam_class_room.exam_id');
        $this->db->where('exam_class_room.fk_branchID', $branchID);
        if ($class_id != '') {
            $this->db->where('exam_class_room.class_id', $class_id);
        }
        if ($exam_id != '') {
            $this->db->where('exam_class_room.exam_id', $exam_id);
        }
        $query = $this->db->get();
        $data = $query->result_array();
        foreach ($data as $key => $value) {
            $this->db->select('exam_class_room.class_room_id,class_room.class_room,exam_class_room.rollno_from,exam_class_room.rollno_to');
            $this->db->from('exam_class_room');
            $this->db->join('class_room', 'class_room.id=exam_class_room.class_room_id');
            $this->db->where('exam_class_room.class_id', $value['class_id']);
            $this->db->where('exam_class_room.section_id', $value['section_id']);
            $query = $this->db->get();
            $data[$key]['class_room'] = $query->result_array();
            //$data[$key]['class_room']=[];
        }
        return $data;
    }

    public function getExamlist($id)
    {
        $this->db->select("classes.class,exam_name.name,exam_name.start_date,exam_name.end_date,exam_name.exam_type_id,exam_name.Isassessment,,exam_schedules.*,subjects.name as subject, subjects.subject_type,subjects.is_practical,subjects.is_theory,exam_schedules.practical_full_marks, CASE WHEN COALESCE(exam_schedules.practical_full_marks, 0) > 0 THEN 'Practical' ELSE 'Theory' END AS paper_type");
        $this->db->from('exam_schedules');
        $this->db->join('subjects', 'subjects.id = exam_schedules.subjects_id');
        $this->db->join('exam_name', 'exam_name.id = exam_schedules.exam_id');
        $this->db->join('classes', 'classes.id = exam_schedules.classes_id');
        $this->db->where('exam_schedules.exam_id', $id);
        $this->db->order_by('subjects.id', 'ASC');
        $query = $this->db->get();
        $result = $query->result_array();
        return $result;
    }
    public function getSubjectAssement($assesments_id)
    {
        $this->db->select("subject_assessment.id as fk_subject_assessment_id,subjects.name as subject_name,subjects.code as subject_code,subjects.subject_type,'subject_wise' AS type, subjects.id as subject_id");
        $this->db->from('subject_assessment');
        $this->db->join('subjects', 'subjects.id=subject_assessment.subject_id');
        $this->db->where('subject_assessment.fk_assesment_id', $assesments_id);
        $query = $this->db->get();
        $rows = $query->num_rows();
        if ($rows > 0) {
            $subject_assessment = $query->result_array();
            foreach ($subject_assessment as $key => $value) {
                $this->db->select("subject_assessment_skill.skill,subject_assessment_skill.full_marks,subject_assessment_skill.type,subject_assessment_skill.id");
                $this->db->from('subject_assessment_skill');
                $this->db->where('subject_assessment_skill.fk_subject_assessment_id', $value['fk_subject_assessment_id']);
                $query = $this->db->get();
                $data = $query->result_array();
                $subject_assessment[$key]['subject_assessment_skill'] = $data;
            }
            return $subject_assessment;
        } else {
            return [];
        }
    }
    public function editExamSchedule($params)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $exam_id = $params['id'];
        $exam_start_date = $params['start_date'];
        $exam_end_date = $params['end_date'];
        $schedule = $params['schedule'];
        $session_id = $params['session_id'];
        $classes_id = $params['classes_id'];
        $section_id = $params['section_id'];

        //print_r($schedule);
        $deleted_subjects = $params['deleted_subjects'];
        if (count($deleted_subjects) > 0) {
            $this->db->where_in('subjects_id', $deleted_subjects);
            $this->db->where('exam_id', $exam_id);
            $this->db->delete('exam_schedules');
        }
        $exam_update = array(
            'name' => $params['exam_name'],
            'start_date' => $exam_start_date,
            'end_date' => $exam_end_date,
        );
        $this->db->where('id', $exam_id);
        $this->db->update('exam_name', $exam_update);
        foreach ($schedule as $key => $value) {
            $arr = array(
                'date_of_exam' => $value['date_of_exam'],
                'start_to' => $value['start_to'],
                'end_from' => $value['end_from'],
                'classes_id' => $classes_id,
                'fk_section_id' => $section_id,
                'session_id' => $session_id,
                'subjects_id' => $value['subjects_id'],
                'exam_id' => $exam_id,
            );

            if ($value['paper_type'] == 'Theory') {
                $arr['full_marks'] = $value['full_marks'];
                $arr['passing_marks'] = $value['passing_marks'];
                $arr['practical_full_marks'] = 0;
                $arr['practical_pass_marks'] = 0;

                $this->db->select('id');
                $this->db->from('exam_schedules');
                $this->db->where('exam_id', $exam_id);
                $this->db->where('subjects_id', $value['subjects_id']);
                $this->db->where("(full_marks != 0 AND full_marks IS NOT null)", null, false);
                $query = $this->db->get();
                $therory_row = $query->num_rows();
                if ($therory_row == 0) {
                    $this->db->insert('exam_schedules', $arr);
                } else {
                    $therory_result = $query->result_array();
                    $this->db->update('exam_schedules', $arr, array('id' => $therory_result[0]['id']));
                }
            }
            if ($value['paper_type'] == 'Practical') {
                $arr['practical_full_marks'] = $value['full_marks'];
                $arr['practical_pass_marks'] = $value['passing_marks'];
                $arr['full_marks'] = 0;
                $arr['passing_marks'] = 0;
                $this->db->select('id');
                $this->db->from('exam_schedules');
                $this->db->where('exam_id', $exam_id);
                $this->db->where('subjects_id', $value['subjects_id']);
                $this->db->where("(practical_full_marks != 0 AND practical_full_marks IS NOT null)", null, false);
                $query = $this->db->get();
                $practical_row = $query->num_rows();
                if ($practical_row == 0) {
                    $this->db->insert('exam_schedules', $arr);
                } else {
                    $practical_result = $query->result_array();
                    $this->db->update('exam_schedules', $arr, array('id' => $practical_result[0]['id']));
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
    public function exam_settings($branchID, $exam_id, $class_id, $section_id)
    {
        $this->db->select('exam_settings.*,DATE_FORMAT(exam_settings.marksheet_issue, "%d-%m-%Y") as marksheet_issue');
        $this->db->from('exam_settings');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('exam_name_id', $exam_id);
        $this->db->where('class_id', $class_id);
        $this->db->where('section_id', $section_id);
        $query = $this->db->get();
        $result = $query->result_array();
        return $result;
    }

    public function updatesubjectWiseSkill($skills_updated, $assesments_skill_addnew,$skills_deleted)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        if (count($skills_updated) > 0) {
            foreach ($skills_updated as $assesments) {
                $data = array(
                    'skill' => $assesments['skill'],
                    'type' => $assesments['type'],
                    'full_marks' => $assesments['full_marks'],
                );
                if (($assesments['sub_id']) != null) {
                    $this->db->update('subject_assessment_skill', $data, array('id' => $assesments['id']));
                }
            }
        }
        if (count($assesments_skill_addnew) > 0) {
            foreach ($assesments_skill_addnew as $assesments) {
                $data = array(
                    'fk_subject_assessment_id' => $assesments['fk_subject_assessment_id'],
                    'fk_subject_id' => $assesments['sub_id'],
                    'skill' => $assesments['skill'],
                    'full_marks' => $assesments['full_marks'],
                    'type' => $assesments['type'],
                );
                $this->db->insert('subject_assessment_skill', $data);
            }
        }
        if (count($skills_deleted) > 0) {
            foreach ($skills_deleted as $assesments) {
                $this->db->delete('subject_assessment_skill', array('id' => $assesments['id']));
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
