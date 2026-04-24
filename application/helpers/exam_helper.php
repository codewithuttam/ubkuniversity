<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

if (!function_exists('calculateTotalsForSubjectType')) {
    function calculateTotalsForSubjectType($branchID, $examID, $studentID, $subjectType)
    {
        $CI = &get_instance();
        $totalTheory = 0;
        $totalAssessment = 0;
        if ($rows = $CI->Exam_model->getmainadinationmarks($branchID, $examID, $studentID, $subjectType)) {
            foreach ($rows as $row) {
                $totalTheory += (float)$row['totaltheory'];
                $exam_type_marks_id = $row['exam_type_marks_id'];
                if ($assessmentRows = $CI->Exam_model->assementMarks($exam_type_marks_id)) {
                    $totalAssessment += (float)$assessmentRows[0]['assessment_total'];
                }
            }
        }
        return array(
            'theory' => $totalTheory,
            'assessment' => $totalAssessment,
            'total' => $totalTheory + $totalAssessment
        );
    }
}
if (!function_exists('coscholastic_category')) {
    function coscholastic_category($branchID, $class_id, $studentID, $exam)
    {
        $CI = &get_instance();
        $coscholastic_category = $CI->Academy_model->getscholasticCategoryByClassIdExam($branchID, $class_id);
        //print_r($coscholastic_category);exit;
        foreach ($coscholastic_category as $co_cat_key => $coscholastic_cat) {
           // $coscholastic = $CI->Exam_model->getcoscholasticListByCategoryIdResult($coscholastic_cat['id'], $branchID, $studentID);
            //print_r($coscholastic);
            
            $coscholastic_category[$co_cat_key]['data'] = $CI->Exam_model->getCoscholasticMarksResult($branchID, $studentID, $exam, $coscholastic_cat['id']);
        }
        //exit;
         return  $coscholastic_category;
    }
}
if (!function_exists('getSubjectAssessmentMarks')) {
    function getSubjectAssessmentMarks($studentID, $subjects_id, $exam)
    {
        $CI = &get_instance();
        if ($subjectAssessmentMarks = $CI->Exam_model->getSubjectAssessment($studentID, $subjects_id, $exam)) {
            $total_assessment_marks = 0;
            $subjectAssessmentdata = array();
            foreach ($subjectAssessmentMarks as $keyAssessment => $assessment) {
                if ($assessment['skill_type'] == 'Regular') {
                    $total_assessment_marks += $assessment['marks'];
                }
            }
            foreach ($subjectAssessmentMarks as $assessment_key => $total_assessment_marks_val) {
                if ($total_assessment_marks_val['fk_subject_id'] == $subjects_id) {
                    $subjectAssessmentMarks[$assessment_key]['total_assessment_marks'] = $total_assessment_marks;
                }
            }
            array_push($subjectAssessmentdata, $subjectAssessmentMarks);
            return array('total_assessment_marks' => $total_assessment_marks, 'subjectAssessmentdata' => $subjectAssessmentdata, 'assessment_full_marks' => $subjectAssessmentMarks[0]['assessment_full_marks']);
        }
    }
}
if (!function_exists('calculateGrade')) {
    function calculateGrade($branchID, $total_marks)
    {
        $CI = &get_instance();
        $grade = $CI->Exam_model->getgrade($branchID);
       // print_r($grade);exit;
        foreach ($grade as $key => $value) {
            if ($total_marks >= $value['mark_from'] && $total_marks <= $value['mark_to']) {
                return $value['grade_title'];
            }
        }
    }
    
}

