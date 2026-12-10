<?php
defined('BASEPATH') || exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| Institution profiles: default words and feature switches per type
| -------------------------------------------------------------------------
| branch.erp_type (school | class | college | university) picks the type. Read by
| InstitutionProfileService, which merges:
|     school words  <-  the type's own words  <-  the school's overrides
| (institution_term_overrides / institution_feature_overrides tables).
|
| Rules
| - The 'school' pack must match today's screens exactly: every live
|   school gets these words.
| - Keys are stable and never shown to users. Never rename a key; add a
|   new one instead. DB columns (class_id, section_id) never change.
| - A feature is listed here only once the backend enforces it, so a
|   frontend reading the profile never sees a switch that does nothing.
*/

$config['institution_type_names'] = array(
    'school'  => 'School',
    'college' => 'College',
    'class'   => 'Coaching Institute',
    'university' => 'University',
);

// term_key => array(singular, plural). 'school' is the complete base list;
// other types list only the words that differ.
$config['institution_terms'] = array(
    'school' => array(
        'institution'      => array('School', 'Schools'),
        'class'            => array('Class', 'Classes'),
        'section'          => array('Section', 'Sections'),
        'class_section'    => array('Class & Section', 'Classes & Sections'),
        'academic_session' => array('Session', 'Sessions'),
        'semester'         => array('Term', 'Terms'),
        'class_teacher'    => array('Class Teacher', 'Class Teachers'),
        'teacher'          => array('Teacher', 'Teachers'),
        'subject'          => array('Subject', 'Subjects'),
        'period'           => array('Period', 'Periods'),
        'homework'         => array('Homework', 'Homework'),
        'roll_no'          => array('Roll No', 'Roll Nos'),
        'admission_no'     => array('Admission No', 'Admission Nos'),
        'promotion_level'  => array('Class', 'Classes'),
        'head'             => array('Principal', 'Principals'),
        'guardian'         => array('Parent', 'Parents'),
        'student'          => array('Student', 'Students'),
    ),
    'college' => array(
        'institution'      => array('College', 'Colleges'),
        'class'            => array('Branch', 'Branches'),
        'section'          => array('Year', 'Years'),
        'class_section'    => array('Branch & Year', 'Branches & Years'),
        'academic_session' => array('Academic Year', 'Academic Years'),
        'semester'         => array('Semester', 'Semesters'),
        'class_teacher'    => array('Mentor', 'Mentors'),
        'teacher'          => array('Faculty', 'Faculty'),
        'period'           => array('Lecture', 'Lectures'),
        'homework'         => array('Assignment', 'Assignments'),
        'admission_no'     => array('Enrollment No', 'Enrollment Nos'),
        'promotion_level'  => array('Year', 'Years'),
        'guardian'         => array('Guardian', 'Guardians'),
    ),
    'class' => array(
        'institution'      => array('Institute', 'Institutes'),
    ),
    // University (U1). class = the programme a student is enrolled in
    // (B.Sc. Physics), section = the semester of that programme. Campus,
    // faculty and department come from uni_org_units, not from these words.
    'university' => array(
        'institution'      => array('University', 'Universities'),
        'class'            => array('Programme', 'Programmes'),
        'section'          => array('Semester', 'Semesters'),
        'class_section'    => array('Programme & Semester', 'Programmes & Semesters'),
        'academic_session' => array('Academic Year', 'Academic Years'),
        'semester'         => array('Semester', 'Semesters'),
        'class_teacher'    => array('Mentor', 'Mentors'),
        'teacher'          => array('Faculty', 'Faculty'),
        'subject'          => array('Course', 'Courses'),
        'period'           => array('Lecture', 'Lectures'),
        'homework'         => array('Assignment', 'Assignments'),
        'admission_no'     => array('Enrolment No', 'Enrolment Nos'),
        'promotion_level'  => array('Semester', 'Semesters'),
        'head'             => array('Vice-Chancellor', 'Vice-Chancellors'),
        'guardian'         => array('Guardian', 'Guardians'),
    ),
);

// feature_key => definition. 'defaults' must contain 'school'; a type
// without its own value uses the school value. 'tenant_editable' lets the
// school admin change it through api/InstitutionProfile/saveFeatures.
$config['institution_features'] = array(
    // Hide UDISE, Samagra ID and previous-school fields on student forms.
    'show_school_only_fields' => array(
        'allowed'         => array('yes', 'no'),
        'defaults'        => array('school' => 'yes', 'college' => 'no', 'university' => 'no'),
        'tenant_editable' => true,
    ),
    // daily  = today's class-wise in/out attendance (student_attendences).
    // period = subject-wise (lecture-wise) attendance from the timetable
    //          (api/subject_attendance/*, subject_attendance_* tables).
    // both   = daily + subject-wise.
    // The daily endpoints are not gated by this switch; it decides which
    // screens the panel/apps show and enables the subject-wise APIs.
    'student_attendance_mode' => array(
        'allowed'         => array('daily', 'period', 'both'),
        'defaults'        => array('school' => 'daily', 'college' => 'period', 'university' => 'period'),
        'tenant_editable' => true,
    ),
    // Push an alert to the student/parent app when a student is marked
    // absent in a lecture (subject-wise attendance only).
    'subject_attendance_absent_alert' => array(
        'allowed'         => array('no', 'yes'),
        'defaults'        => array('school' => 'no'),
        'tenant_editable' => true,
    ),
    // Semester screens. Switched to 'yes' for colleges with phase 6.
    'semesters_enabled' => array(
        'allowed'         => array('no'),
        'defaults'        => array('school' => 'no'),
        'tenant_editable' => false,
    ),
);
