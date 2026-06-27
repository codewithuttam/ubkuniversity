<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
defined('BASEPATH') OR exit('No direct script access allowed');


$route['default_controller'] = 'welcome/';
$route['payment'] = 'api/admin/Admin/fetchPaymentLinkData';

//=====Timetable API Routes---------->>
$route['api/timetable/save'] = 'api/Timetable/save';
$route['api/timetable/class/(:num)/section/(:num)'] = 'api/Timetable/classTimetable/$1/$2';
$route['api/timetable/teacher/(:num)'] = 'api/Timetable/teacherTimetable/$1';
$route['api/timetable/delete/(:num)/(:num)'] = 'api/Timetable/deleteTimetable/$1/$2';

// Backward-compatible aliases for renamed API methods
$route['api/branchapi/frontoffice/delete_enquiry/(:num)'] = 'api/branchapi/Frontoffice/deleteEnquiry/$1';
$route['api/branchapi/frontoffice/deletevisitors_purpose/(:num)'] = 'api/branchapi/Frontoffice/deleteVisitorsPurpose/$1';
$route['api/branchapi/academy/assign_class_subjects'] = 'api/branchapi/Academy/assignClassSubjects';
$route['api/branchapi/academy/addcoscholastic_category'] = 'api/branchapi/Academy/addCoscholasticCategory';
$route['api/branchapi/academy/getcoscholastic_category'] = 'api/branchapi/Academy/getCoscholasticCategory';
$route['api/branchapi/academy/add_coscholastic_skill'] = 'api/branchapi/Academy/addCoscholasticSkill';
$route['api/branchapi/library/BookCategorytable'] = 'api/branchapi/Library/bookCategoryTable';
// $route['404_override'] = '';
// $route['translate_uri_dashes'] = FALSE;

//=====Admin Page Routes---------->>


