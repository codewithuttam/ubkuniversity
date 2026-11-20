<?php

defined('BASEPATH') || exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| Subject-wise (lecture-wise) student attendance
| -------------------------------------------------------------------------
| Read by libraries/subject_attendance/SubjectAttendanceService.php.
| Tables: subject_attendance_master / _details / _substitutes
| (database/subject_wise_attendance_migration.sql); semesters in
| academic_terms (database/academic_terms_migration.sql).
|
| The module is switched on per institute by the institution feature
| student_attendance_mode (config/institution_profiles.php):
|   daily  -> only the existing daily attendance (these APIs answer 403)
|   period -> subject-wise attendance
|   both   -> daily + subject-wise
| The existing daily attendance (student_attendences) is never touched.
*/

// status code => label + how it counts in percentages:
//   present  -> counted as held and attended
//   absent   -> counted as held, not attended
//   excluded -> not counted at all (neither held nor attended)
// Codes are stored as-is in subject_attendance_details.status (max 3 chars).
// Never rename a code once data exists; add a new one instead.
$config['statuses'] = array(
    'P'  => array('label' => 'Present', 'counts_as' => 'present'),
    'A'  => array('label' => 'Absent',  'counts_as' => 'absent'),
    'L'  => array('label' => 'Late',    'counts_as' => 'present'),
    'LV' => array('label' => 'Leave',   'counts_as' => 'absent'),
    'OD' => array('label' => 'On Duty', 'counts_as' => 'present'),
);

// Status that counts as "absent" for parent alerts.
$config['absent_status'] = 'A';

// How many days back a teacher may still mark / correct a lecture.
// 0 = only on the lecture day. Admins can always correct (any past date).
$config['teacher_edit_days'] = 0;

// true = any teacher may mark any lecture (no substitute assignment needed).
// false = a teacher may mark only the lectures they take: their timetable
//         lectures, lectures an admin gave them as substitute
//         (api/subject_attendance/substitutes) and their extra lectures.
$config['allow_substitute'] = false;

// Default minimum attendance % for the shortage report and the student card.
// Callers may pass ?min_percent= to override it per request.
$config['default_min_percent'] = 75;

// Longest date range (days) accepted by the reports.
$config['max_report_days'] = 400;
