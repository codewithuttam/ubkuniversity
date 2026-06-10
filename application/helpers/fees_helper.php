<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
if (!defined('BASEPATH')) {
        exit('No direct script access allowed');
}
class Feeshelper
{

        public static function getStudentExceptCourseDue($studentIds, $class, $section_id, $batch_id, $branchID, $searchDate, $session_end, $academy_session_id)
        {
                /* HERE WE WILL FETCH THE ALL STUDNET DATA Except Course Due FOR FEES MASTER */
                $ci = get_instance();
                $ci->load->model('CommonModel');
                $ci->load->model('StudentModel');
                $ci->load->model('FeesCollectionModel');
             
                if ($exceptCourseDueStudentData = $ci->StudentModel->getStudentExceptCourseDue($studentIds, $class, $section_id, $batch_id)) {
                        $pay_allFees_materFees = array();
                        foreach ($exceptCourseDueStudentData as $key => $students) {
                                $student_Admission_date = $students['admission_date'];
                                $category_id = $students['category_id'];
                                if ($searchDate < $student_Admission_date) {
                                        $searchDate = $student_Admission_date;
                                }
                                $student_id = $students['student_id'];
                                $fees_master_data = $ci->FeesCollectionModel->getFeesMasterDetails($branchID, $class, $academy_session_id, $category_id);

                                foreach ($fees_master_data as $key => $fees_master) {
                                        if ($fees_master['fees_start_date'] < $student_Admission_date) {
                                                $fees_due_date  = strtotime($student_Admission_date);
                                        } else {
                                                $fees_due_date = strtotime($fees_master['fees_start_date']);
                                        }
                                        $time = strtotime($session_end);
                                        $dynamic_search_date = date("Y-m-d", strtotime("-1 month", $time));

                                        if ($fees_master['fees_start_date'] < $student_Admission_date) {
                                                $start    = (new DateTime($student_Admission_date));
                                        } else {
                                                $start    = (new DateTime($fees_master['fees_start_date']));
                                        }


                                        $end      = (new DateTime($dynamic_search_date))->modify('first day of next month');
                                        /*---------------------------CALCULATE THE DATE MONTHS BETWEEN FEES START DATE AND SEARCH DATE START HERE--------------------------------------------------------*/
                                        $interval = DateInterval::createFromDateString('1 month');
                                        $period_month   = new DatePeriod($start, $interval, $end);
                                        /*---------------------------CALCULATE THE DATE  Quartes BETWEEN FEES START DATE AND SEARCH DATE START HERE--------------------------------------------------------*/
                                        $qartesinterval = DateInterval::createFromDateString('3 month');
                                        $period_qutore   = new DatePeriod($start, $qartesinterval, $end);
                                        /*---------------------------CALCULATE THE DATE  Six Months Diffrence BETWEEN FEES START DATE AND SEARCH DATE START HERE--------------------------------------------------------*/
                                        $half_year_interval = DateInterval::createFromDateString('6 month');
                                        $half_yearly_period   = new DatePeriod($start, $half_year_interval, $end);
                                        if (@$fees_master['duration'] == 'yearly') {
                                                if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $searchDate, $student_id)) {
                                                        array_push($pay_allFees_materFees, $students['student_id']);
                                                }
                                        }

                                        if (@$fees_master['duration'] == 'one_time_without_admission') {
                                                if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $searchDate, $student_id)) {
                                                        array_push($pay_allFees_materFees, $students['student_id']);
                                                }
                                        }
                                        if (@$fees_master['duration'] == 'one_time_without_admission') {
                                                if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $searchDate, $student_id)) {
                                                        array_push($pay_allFees_materFees, $students['student_id']);
                                                }
                                        }
                                        if (@$fees_master['duration'] == 'monthly') {
                                                foreach ($period_month as $dt) {
                                                        if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $dt->format("Y-m-d"), $student_id)) {
                                                                array_push($pay_allFees_materFees, $students['student_id']);
                                                        }
                                                }
                                        }
                                        if (@$fees_master['duration'] == 'quarterly') {
                                                foreach ($period_qutore as $qutore_date) {
                                                        $nextdate = $qutore_date->format("Y-m-d");
                                                        $validate_date_quarter = date('Y-m-d', strtotime('+3 month', strtotime($nextdate)));
                                                        if ($validate_date_quarter <= $session_end && $validate_date_quarter >= $fees_master['fees_start_date']) {
                                                                if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $nextdate, $student_id)) {
                                                                        array_push($pay_allFees_materFees, $students['student_id']);
                                                                }
                                                        }
                                                }
                                        }
                                        if (@$fees_master['duration'] == 'half_yearly') {
                                                foreach ($half_yearly_period as $half_year_next_date) {
                                                        $nextdate = $half_year_next_date->format("Y-m-d");
                                                        if ($nextdate <= $session_end && $nextdate >= $fees_master['fees_start_date']) {
                                                                if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $nextdate, $student_id)) {
                                                                        array_push($pay_allFees_materFees, $students['student_id']);
                                                                }
                                                        }
                                                }
                                        }
                                }
                        }
                        return   array_unique($pay_allFees_materFees);
                } else {
                        return false;
                }
        }

        public static function getStudentStudentPaidUpcomingFees($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id)
        {
                $ci = get_instance();
                $ci->load->model('CommonModel');
                $ci->load->model('StudentModel');
                $ci->load->model('FeesCollectionModel');
                $fee_receipt_setting = $ci->CommonModel->fetch_all_table_new('fee_receipt_setting', array('fk_branchID' => $branchID));
                $upfront_payment_months = $fee_receipt_setting[0]['upfront_payment_months'];
                $feestartfrom_studentadmission = $fee_receipt_setting[0]['feestartfrom_studentadmission'];

                $searchDate = date('Y-m-d', strtotime($searchDate . "+$upfront_payment_months months"));
                $next_upcomingDueDate = array();
                $student_AdmissionDetails = $ci->StudentModel->getstudentAdmissionDetails($student_id);
                $student_Admission_date = @$student_AdmissionDetails[0]['admission_date'];
                $category_id = $student_AdmissionDetails[0]['category_id'];


                if ($searchDate < $student_Admission_date) {
                        $searchDate = $student_Admission_date;
                }


                $fees_master_data = $ci->FeesCollectionModel->getFeesMasterDetails($branchID, $class, $academy_session_id, $category_id);
                //print_r($fees_master_data); exit;
              
                $fees_master_extraCurricular = $ci->FeesCollectionModel->extraCurricularFeesMasterDetails($branchID, $academy_session_id, $student_id);
                if (count($fees_master_extraCurricular) > 0) {
                        $final_fees_master = array_merge($fees_master_data, $fees_master_extraCurricular);
                } else {
                        $final_fees_master = $fees_master_data;
                }
                $fees_index_id = 1;
                foreach ($final_fees_master as  $fees_master) {
                        $time = strtotime($session_end);
                        $dynamic_search_date = date("Y-m-d", strtotime("-1 month", $time));
                        /*=================OPTION TO SET THE FESS DURARTION START FROM ADMISSION DATE / FROM SESSION============================================*/
                        if ($feestartfrom_studentadmission == 1) {
                                if ($fees_master['fees_start_date'] < $student_Admission_date) {
                                        $start_admission    = (new DateTime($student_Admission_date));
                                        $start_admission->modify('first day of this month');
                                        $start = $start_admission;
                                } else {
                                        $start    = (new DateTime($fees_master['fees_start_date']));
                                }
                        } else {
                                $start    = (new DateTime($fees_master['fees_start_date']));
                        }
                        /*=================OPTION TO SET THE FESS DURARTION START FROM ADMISSION DATE / FROM SESSION============================================*/
                        $end      = (new DateTime($dynamic_search_date));
                        /*---------------------------CALCULATE THE DATE MONTHS BETWEEN FEES START DATE AND SEARCH DATE START HERE--------------------------------------------------------*/
                        $interval = DateInterval::createFromDateString('1 month');
                        $period_month   = new DatePeriod($start, $interval, $end);
                        /*---------------------------CALCULATE THE DATE  Quartes BETWEEN FEES START DATE AND SEARCH DATE START HERE--------------------------------------------------------*/
                        $qartesinterval = DateInterval::createFromDateString('3 month');
                        $period_qutore   = new DatePeriod($start, $qartesinterval, $end);
                        /*---------------------------CALCULATE THE DATE  Six Months Diffrence BETWEEN FEES START DATE AND SEARCH DATE START HERE--------------------------------------------------------*/
                        $half_year_interval = DateInterval::createFromDateString('6 month');
                        $half_yearly_period   = new DatePeriod($start, $half_year_interval, $end);
                        if (@$fees_master['duration'] == 'yearly') {
                                if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $searchDate, $student_id)) {
                                        if ($fees_master['fees_start_date'] < $student_Admission_date) {
                                                $next_yearly_duedate = $student_Admission_date;
                                        } else {
                                                $next_yearly_duedate = $fees_master['fees_start_date'];
                                        }
                                        $fees_master['fess_type'] = 'fess';
                                        $fees_master['next_due_date'] = $next_yearly_duedate;
                                        $fees_master['fees_index_id'] = $fees_index_id;
                                        $fees_master['late_fine'] = 0;
                                        array_push($next_upcomingDueDate, $fees_master);
                                        $fees_index_id++;
                                }
                        }
                        if (@$fees_master['duration'] == 'one_time_without_admission') {
                                if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $searchDate, $student_id)) {
                                        if ($fees_master['fees_start_date'] < $student_Admission_date) {
                                                $next_yearly_duedate = $student_Admission_date;
                                        } else {
                                                $next_yearly_duedate = $fees_master['fees_start_date'];
                                        }
                                        $fees_master['fess_type'] = 'fess';
                                        $fees_master['next_due_date'] = $next_yearly_duedate;
                                        $fees_master['fees_index_id'] = $fees_index_id;
                                        $fees_master['late_fine'] = 0;
                                        array_push($next_upcomingDueDate, $fees_master);
                                        $fees_index_id++;
                                }
                        }
                        if (@$fees_master['duration'] == 'monthly') {
                                foreach ($period_month as $dt) {
                                        if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $dt->format("Y-m-d"), $student_id)) {
                                                $fees_master['fess_type'] = 'fess';
                                                $fees_master['next_due_date'] = $dt->format("Y-m-d");
                                                $fees_master['fees_index_id'] = $fees_index_id;
                                                array_push($next_upcomingDueDate, $fees_master);
                                                $fees_index_id++;
                                        }
                                }
                        }
                        if (@$fees_master['duration'] == 'quarterly') {
                                foreach ($period_qutore as $qutore_date) {
                                        $nextdate = $qutore_date->format("Y-m-d");
                                        $validate_date_quarter = date('Y-m-d', strtotime('+3 month', strtotime($nextdate)));
                                        if ($validate_date_quarter <= $session_end && $validate_date_quarter >= $fees_master['fees_start_date']) {
                                                if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $nextdate, $student_id)) {
                                                        $fees_master['fess_type'] = 'fess';
                                                        $fees_master['next_due_date'] = $nextdate;
                                                        $fees_master['fees_index_id'] = $fees_index_id;
                                                        array_push($next_upcomingDueDate, $fees_master);
                                                        $fees_index_id++;
                                                }
                                        }
                                }
                        }
                        if (@$fees_master['duration'] == 'half_yearly') {
                                foreach ($half_yearly_period as $half_year_next_date) {
                                        $nextdate = $half_year_next_date->format("Y-m-d");
                                        /// echo  $nextdate;exit;
                                        //$validate_half_yearly = date('Y-m-d', strtotime('+6 month', strtotime($nextdate)));
                                        if ($nextdate <= $session_end && $nextdate >= $fees_master['fees_start_date']) {
                                                if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $nextdate, $student_id)) {
                                                        $fees_master['next_due_date'] = $nextdate;
                                                        $fees_master['fess_type'] = 'fess';
                                                        $fees_master['fees_index_id'] = $fees_index_id;
                                                        array_push($next_upcomingDueDate, $fees_master);
                                                        $fees_index_id++;
                                                }
                                        }
                                }
                        }
                }


                return $next_upcomingDueDate;
        }
        public static function getStudentStudentPaidUpcomingFeesFeesReport($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id)
        {
                $ci = get_instance();
                $ci->load->model('CommonModel');
                $ci->load->model('StudentModel');
                $ci->load->model('FeesCollectionModel');
                $next_upcomingDueDate = array();
                $student_AdmissionDetails = $ci->StudentModel->getstudentAdmissionDetails($student_id);
                $latedata = $ci->CommonModel->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
                $todayDate =  Date("Y-m-d");
                $student_Admission_date = @$student_AdmissionDetails[0]['admission_date'];
                $category_id = @$student_AdmissionDetails[0]['category_id'];
                if ($searchDate < $student_Admission_date) {
                        $searchDate = $student_Admission_date;
                }
                $fees_index_id = 1;
                $fees_master_data = $ci->FeesCollectionModel->getFeesMasterDetails($branchID, $class, $academy_session_id, $category_id);
                $fees_master_extraCurricular = $ci->FeesCollectionModel->extraCurricularFeesMasterDetails($branchID, $academy_session_id, $student_id);
                if (count($fees_master_extraCurricular) > 0) {
                        $final_fees_master = array_merge($fees_master_data, $fees_master_extraCurricular);
                } else {
                        $final_fees_master = $fees_master_data;
                }

                foreach ($final_fees_master as  $fees_master) {
                        if ($fees_master['fees_start_date'] < $student_Admission_date) {
                                $fees_due_date  = strtotime($student_Admission_date);
                        } else {
                                $fees_due_date = strtotime($fees_master['fees_start_date']);
                        }

                        $search_time = strtotime($searchDate);
                        $fess_due_day = date('d', $fees_due_date);
                        /*----------------generate the Due date from fees master start date-----------------------------*/
                        $search_month = date('m', $fees_due_date);
                        $search_year = date('Y', $fees_due_date);
                        $date = date_create($searchDate);
                        $date->format('Y-m-d');
                        date_date_set(
                                $date,
                                date_format($date, 'Y'),
                                date_format($date, 'm'),
                                $fess_due_day
                        );
                        $dynamic_search_date =  $date->format('Y-m-d');
                        if ($fees_master['fees_start_date'] < $student_Admission_date) {
                                $start    = (new DateTime($student_Admission_date));
                        } else {
                                $start    = (new DateTime($fees_master['fees_start_date']));
                        }




                        $end      = (new DateTime($session_end));
                        /*---------------------------CALCULATE THE DATE MONTHS BETWEEN FEES START DATE AND SEARCH DATE START HERE--------------------------------------------------------*/
                        $interval = DateInterval::createFromDateString('1 month');
                        $period_month   = new DatePeriod($start, $interval, $end);
                        /*---------------------------CALCULATE THE DATE  Quartes BETWEEN FEES START DATE AND SEARCH DATE START HERE--------------------------------------------------------*/
                        $qartesinterval = DateInterval::createFromDateString('3 month');
                        $period_qutore   = new DatePeriod($start, $qartesinterval, $end);
                        /*---------------------------CALCULATE THE DATE  Six Months Diffrence BETWEEN FEES START DATE AND SEARCH DATE START HERE--------------------------------------------------------*/
                        $half_year_interval = DateInterval::createFromDateString('6 month');
                        $half_yearly_period   = new DatePeriod($start, $half_year_interval, $end);
                        if (@$fees_master['duration'] == 'yearly' && $fees_master['extra_curricular_activity']) {
                                if ($student_ids_duePayment = $ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $searchDate, $student_id)) {
                                        if ($fees_master['fees_start_date'] < $student_Admission_date) {
                                                $next_yearly_duedate = $student_Admission_date;
                                        } else {
                                                $next_yearly_duedate = $fees_master['fees_start_date'];
                                        }
                                        $fees_master['fess_type'] = 'fess';
                                        $fees_master['next_due_date'] = $next_yearly_duedate;
                                        $fees_master['fees_index_id'] = $fees_index_id;
                                        $fees_master['late_fine'] = 0;
                                        array_push($next_upcomingDueDate, $fees_master);
                                        $fees_index_id++;
                                }
                        }
                        if (@$fees_master['duration'] == 'one_time_without_admission') {
                                if ($student_ids_duePayment = $ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $searchDate, $student_id)) {
                                        if ($fees_master['fees_start_date'] < $student_Admission_date) {
                                                $next_yearly_duedate = $student_Admission_date;
                                        } else {
                                                $next_yearly_duedate = $fees_master['fees_start_date'];
                                        }
                                        $fees_master['fess_type'] = 'fess';
                                        $fees_master['next_due_date'] = $next_yearly_duedate;
                                        $fees_master['fees_index_id'] = $fees_index_id;
                                        $fees_master['late_fine'] = 0;
                                        array_push($next_upcomingDueDate, $fees_master);
                                        $fees_index_id++;
                                }
                        }
                        if (@$fees_master['duration'] == 'monthly') {
                                foreach ($period_month as  $dt) {
                                        if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $dt->format("Y-m-d"), $student_id)) {
                                                $fees_due_date = $dt->format("Y-m-d");
                                                if (Date("Y-m-d") > $dt->format("Y-m-d")) {
                                                        $datetime1 = new DateTime($todayDate);
                                                        $datetime2 = new DateTime($fees_due_date);
                                                        $difference = $datetime1->diff($datetime2);
                                                        $nodays = $difference->days;
                                                        /*------No Of Months Diffrence-------*/
                                                        $Months = $datetime2->diff($datetime1);
                                                        $howeverManyMonths = (($Months->y) * 12) + ($Months->m);
                                                        if ($latedata > 0) {
                                                                $fine_type = $latedata[0]['fine_type'];
                                                                $fine_amount = $latedata[0]['fine_amount'];
                                                                if ($fine_type == "one_time") {
                                                                        $fees_master['late_fine'] =  $fine_amount;
                                                                }
                                                                if ($fine_type == "per_day") {
                                                                        $fees_master['late_fine'] = $nodays * $fine_amount;
                                                                }
                                                                if ($fine_type == "per_month") {
                                                                        $fees_master['late_fine'] = $howeverManyMonths * $fine_amount;
                                                                }
                                                        }
                                                } else {

                                                        $fees_master['late_fine'] = 0;
                                                }
                                                $fees_master['fess_type'] = 'fess';
                                                $fees_master['next_due_date'] = $dt->format("Y-m-d");
                                                $fees_master['fees_index_id'] = $fees_index_id;
                                                array_push($next_upcomingDueDate, $fees_master);
                                                $fees_index_id++;
                                        }
                                }
                        }
                        if (@$fees_master['duration'] == 'quarterly') {
                                foreach ($period_qutore as $qutore_date) {
                                        $nextdate = $qutore_date->format("Y-m-d");
                                        $validate_date_quarter = date('Y-m-d', strtotime('+3 month', strtotime($nextdate)));
                                        if ($validate_date_quarter <= $session_end && $validate_date_quarter >= $fees_master['fees_start_date']) {
                                                if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $nextdate, $student_id)) {

                                                        if (Date("Y-m-d") > $nextdate) {
                                                                $datetime1 = new DateTime($todayDate);
                                                                $datetime2 = new DateTime($nextdate);
                                                                $difference = $datetime1->diff($datetime2);
                                                                $nodays = $difference->days;
                                                                /*------No Of Months Diffrence-------*/
                                                                $Months = $datetime2->diff($datetime1);
                                                                $howeverManyMonths = (($Months->y) * 12) + ($Months->m);
                                                                if ($latedata > 0) {
                                                                        $fine_type = $latedata[0]['fine_type'];
                                                                        $fine_amount = $latedata[0]['fine_amount'];
                                                                        if ($fine_type == "one_time") {
                                                                                $fees_master['late_fine'] =  $fine_amount;
                                                                        }
                                                                        if ($fine_type == "per_day") {
                                                                                $fees_master['late_fine'] = $nodays * $fine_amount;
                                                                        }
                                                                        if ($fine_type == "per_month") {
                                                                                $fees_master['late_fine'] = $howeverManyMonths * $fine_amount;
                                                                        }
                                                                }
                                                        } else {

                                                                $fees_master['late_fine'] = 0;
                                                        }
                                                        $fees_master['fess_type'] = 'fess';
                                                        $fees_master['next_due_date'] = $nextdate;
                                                        $fees_master['fees_index_id'] = $fees_index_id;
                                                        array_push($next_upcomingDueDate, $fees_master);
                                                        $fees_index_id++;
                                                }
                                        }
                                }
                        }
                        if (@$fees_master['duration'] == 'half_yearly') {
                                foreach ($half_yearly_period as $half_year_next_date) {
                                        $nextdate = $half_year_next_date->format("Y-m-d");
                                        /// echo  $nextdate;exit;
                                        $validate_half_yearly = date('Y-m-d', strtotime('+6 month', strtotime($nextdate)));
                                        if ($nextdate <= $session_end && $nextdate >= $fees_master['fees_start_date']) {
                                                if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $nextdate, $student_id)) {

                                                        if ($todayDate > $nextdate) {
                                                                $datetime1 = new DateTime($todayDate);
                                                                $datetime2 = new DateTime($nextdate);
                                                                $difference = $datetime1->diff($datetime2);
                                                                $nodays = $difference->days;
                                                                /*------No Of Months Diffrence-------*/
                                                                $Months = $datetime2->diff($datetime1);
                                                                $howeverManyMonths = (($Months->y) * 12) + ($Months->m);
                                                                if ($latedata > 0) {
                                                                        $fine_type = $latedata[0]['fine_type'];
                                                                        $fine_amount = $latedata[0]['fine_amount'];
                                                                        if ($fine_type == "one_time") {
                                                                                $fees_master['late_fine'] =  $fine_amount;
                                                                        }
                                                                        if ($fine_type == "per_day") {
                                                                                $fees_master['late_fine'] = $nodays * $fine_amount;
                                                                        }
                                                                        if ($fine_type == "per_month") {
                                                                                $fees_master['late_fine'] = $howeverManyMonths * $fine_amount;
                                                                        }
                                                                }
                                                        } else {

                                                                $fees_master['late_fine'] = 0;
                                                        }
                                                        $fees_master['next_due_date'] = $nextdate;
                                                        $fees_master['fess_type'] = 'fess';
                                                        $fees_master['fees_index_id'] = $fees_index_id;
                                                        array_push($next_upcomingDueDate, $fees_master);
                                                        $fees_index_id++;
                                                }
                                        }
                                }
                        }
                }


                return $next_upcomingDueDate;
        }


        public function getTransportFeesDue($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id, $upcoming_feescount)
        {
                $i = $upcoming_feescount + 1;
                $ci = get_instance();
                $ci->load->model('CommonModel');
                $ci->load->model('StudentModel');
                $ci->load->model('FeesCollectionModel');
                $next_upcomingDueDate = array();
                $studentTrasportAssignData = $ci->FeesCollectionModel->searchStudentTransportfees($branchID, $student_id);
                if (count($studentTrasportAssignData) > 0) {
                        if ($studentTrasportAssignData[0]['service_push'] != "" || $studentTrasportAssignData[0]['service_push'] != null) {
                                $service_push = json_decode($studentTrasportAssignData[0]['service_push'], true);
                        } else {

                                $service_push = array();
                        }
                } else {
                        $service_push = array();
                }
                $latedata = $ci->CommonModel->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
                $trasport_Assign_date = $studentTrasportAssignData[0]['fees_start_date'];
                $fees_due_date = strtotime($trasport_Assign_date);
                $todayDate =  Date("Y-m-d");
                /*----------------generate the Due date from fees master start date-----------------------------*/
                $fess_due_day = date('d', $fees_due_date);
                $search_month = date('m', $fees_due_date);
                $search_year = date('Y', $fees_due_date);
                $date = date_create($searchDate);
                $date->format('Y-m-d');
                date_date_set(
                        $date,
                        date_format($date, 'Y'),
                        date_format($date, 'm'),
                        $fess_due_day
                );
               $dynamic_search_date =  $date->format('Y-m-d');
                $start    = (new DateTime($trasport_Assign_date));
                // $end      = new DateTime($searchDate);
                $end      = new DateTime($session_end);

                /*---------------------------CALCULATE THE DATE MONTHS BETWEEN FEES START DATE AND SEARCH DATE START HERE--------------------------------------------------------*/
                $interval = DateInterval::createFromDateString('1 month');
                $period_month   = new DatePeriod($start, $interval, $end);
                foreach ($period_month as $monthkey => $dt) {
                        $fees_due_date = $dt->format("Y-m-d");
                        if ($ci->FeesCollectionModel->searchTrasportFess($branchID, $dt->format("Y-m-d"), $student_id)) {
                                //  print_r($trasport_fees_master);exit;
                                $nextdate = $dt->format("Y-m-d");
                                if (Date("Y-m-d") > $nextdate) {
                                        $datetime1 = new DateTime($todayDate);
                                        $datetime2 = new DateTime($nextdate);
                                        $difference = $datetime1->diff($datetime2);
                                        $nodays = $difference->days;
                                        /*------No Of Months Diffrence-------*/
                                        $Months = $datetime2->diff($datetime1);
                                        $howeverManyMonths = (($Months->y) * 12) + ($Months->m);
                                        if ($latedata > 0) {
                                                $late_fine = $latedata[0]['fine_type'];
                                                $fine_amount = $latedata[0]['fine_amount'];
                                                $fine_type = $latedata[0]['fine_type'];
                                                if ($fine_type == "one_time") {
                                                        $next_upcomingDueDate[$monthkey]['late_fine'] =  $fine_amount;
                                                }
                                                if ($fine_type == "per_day") {
                                                        $next_upcomingDueDate[$monthkey]['late_fine'] = $nodays * $fine_amount;
                                                }
                                                if ($fine_type == "per_month") {
                                                        $next_upcomingDueDate[$monthkey]['late_fine'] = $howeverManyMonths * $fine_amount;
                                                }
                                        }
                                } else {

                                        $next_upcomingDueDate[$monthkey]['late_fine'] = 0;
                                }

                                $due_amount = $studentTrasportAssignData[0]['due_amount'];
                                $months =  $dt->format("Y-m");
                                if (is_array($service_push)) {
                                        if (in_array($months, $service_push, true)) {
                                                $due_amount = 0;
                                        }
                                }

                                $next_upcomingDueDate[$monthkey]['next_due_date'] = $dt->format("Y-m-d");
                                $next_upcomingDueDate[$monthkey]['duration'] = 'monthly';
                                $next_upcomingDueDate[$monthkey]['fess_type'] = 'transport_fess';
                                $next_upcomingDueDate[$monthkey]['session_id'] = $academy_session_id;
                                $next_upcomingDueDate[$monthkey]['fees_name'] = 'Transport Fees';
                                $next_upcomingDueDate[$monthkey]['due_amount'] = $due_amount;
                                $next_upcomingDueDate[$monthkey]['fees_index_id'] =  $i++;
                                $next_upcomingDueDate[$monthkey]['routes_assign_id'] = $studentTrasportAssignData[0]['routes_assign_id'];
                        }
                }
                return $next_upcomingDueDate;
        }
        public function getTransportFeesstudentLedger($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id, $upcoming_feescount)
        {
                $i = $upcoming_feescount + 1;
                $ci = get_instance();
                $ci->load->model('CommonModel');
                $ci->load->model('StudentModel');
                $ci->load->model('FeesCollectionModel');
                $next_upcomingDueDate = array();
                $studentTrasportAssignData = $ci->FeesCollectionModel->searchStudentTransportfees($branchID, $student_id);
                if (!empty($studentTrasportAssignData)) {
                        $service_push = json_decode($studentTrasportAssignData[0]['service_push'], true);
                } else {
                        $service_push = array();
                }


                $latedata = $ci->CommonModel->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
                $trasport_Assign_date = $studentTrasportAssignData[0]['fees_start_date'];
                $fees_due_date = strtotime($trasport_Assign_date);
                $todayDate =  Date("Y-m-d");
                /*----------------generate the Due date from fees master start date-----------------------------*/
                $fess_due_day = date('d', $fees_due_date);
                $search_month = date('m', $fees_due_date);
                $search_year = date('Y', $fees_due_date);
                $date = date_create($searchDate);
                $date->format('Y-m-d');
                date_date_set(
                        $date,
                        date_format($date, 'Y'),
                        date_format($date, 'm'),
                        $fess_due_day
                );
                $dynamic_search_date =  $date->format('Y-m-d');
                $start    = (new DateTime($trasport_Assign_date));
                $end      = (new DateTime($session_end));
                /*---------------------------CALCULATE THE DATE MONTHS BETWEEN FEES START DATE AND SEARCH DATE START HERE--------------------------------------------------------*/
                $interval = DateInterval::createFromDateString('1 month');
                $period_month   = new DatePeriod($start, $interval, $end);
                foreach ($period_month as $monthkey => $dt) {
                        $fees_due_date = $dt->format("Y-m-d");
                        if ($ci->FeesCollectionModel->searchTrasportFess($branchID, $dt->format("Y-m-d"), $student_id)) {
                                $nextdate = $dt->format("Y-m-d");
                                if (Date("Y-m-d") > $nextdate) {
                                        $datetime1 = new DateTime($todayDate);
                                        $datetime2 = new DateTime($nextdate);
                                        $difference = $datetime1->diff($datetime2);
                                        $nodays = $difference->days;
                                        /*------No Of Months Diffrence-------*/
                                        $Months = $datetime2->diff($datetime1);
                                        $howeverManyMonths = (($Months->y) * 12) + ($Months->m);
                                        if ($latedata > 0) {
                                                $late_fine = $latedata[0]['fine_type'];
                                                $fine_amount = $latedata[0]['fine_amount'];
                                                $fine_type = $latedata[0]['fine_type'];
                                                if ($fine_type == "one_time") {
                                                        $next_upcomingDueDate[$monthkey]['late_fine'] =  $fine_amount;
                                                }
                                                if ($fine_type == "per_day") {
                                                        $next_upcomingDueDate[$monthkey]['late_fine'] = $nodays * $fine_amount;
                                                }
                                                if ($fine_type == "per_month") {
                                                        $next_upcomingDueDate[$monthkey]['late_fine'] = $howeverManyMonths * $fine_amount;
                                                }

                                        }
                                } else {

                                        $next_upcomingDueDate[$monthkey]['late_fine'] = 0;
                                }
                                $due_amount = $studentTrasportAssignData[0]['due_amount'];
                                // $months =  $dt->format("Y-m");
                                // if (in_array($months, $service_push, true)) {
                                //         $due_amount = 0;
                                // }
                                $next_upcomingDueDate[$monthkey]['next_due_date'] = $dt->format("Y-m-d");
                                $next_upcomingDueDate[$monthkey]['duration'] = 'monthly';
                                $next_upcomingDueDate[$monthkey]['fess_type'] = 'transport_fess';
                                $next_upcomingDueDate[$monthkey]['session_id'] = $academy_session_id;
                                $next_upcomingDueDate[$monthkey]['fees_name'] = 'Transport Fees';
                                $next_upcomingDueDate[$monthkey]['due_amount'] = $due_amount;
                                $next_upcomingDueDate[$monthkey]['fees_index_id'] =  $i++;
                        }
                }
                return $next_upcomingDueDate;
        }

        public function calculateLibaryFine($fine_amount, $return_date)
        {
                if (empty($return_date)) {
                        return 0;
                }
                $now = date('Y-m-d'); // or your date as well
                $date1 = new DateTime($now);
                $date2 = new DateTime($return_date);
                $days  = $date2->diff($date1)->format('%a');
                if ($days > 0) {
                        return $fine_amount * $days;
                }
        }



        public static function getstudentLedgerUpcomingReport($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id)
        {
             //   echo $session_end;
                $ci = get_instance();
                $ci->load->model('CommonModel');
                $ci->load->model('StudentModel');
                $ci->load->model('FeesCollectionModel');
                $fee_receipt_setting = $ci->CommonModel->fetch_all_table_new('fee_receipt_setting', array('fk_branchID' => $branchID));
                $feestartfrom_studentadmission = $fee_receipt_setting[0]['feestartfrom_studentadmission'];
                $currentMonth = date('Y-m');
                $next_upcomingDueDate = array();
                $student_AdmissionDetails = $ci->StudentModel->getstudentAdmissionDetails($student_id);
                $latedata = $ci->CommonModel->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
                $todayDate =  Date("Y-m-d");
                $student_Admission_date = $student_AdmissionDetails[0]['admission_date'];
                $category_id = $student_AdmissionDetails[0]['category_id'];

                if ($searchDate < $student_Admission_date) {
                        $searchDate = $student_Admission_date;
                }


                $fees_master_data = $ci->FeesCollectionModel->getFeesMasterDetails($branchID, $class, $academy_session_id, $category_id);
                $fees_master_extraCurricular = $ci->FeesCollectionModel->extraCurricularFeesMasterDetails($branchID, $academy_session_id, $student_id);
                if (count($fees_master_extraCurricular) > 0) {
                        $final_fees_master = array_merge($fees_master_data, $fees_master_extraCurricular);
                } else {
                        $final_fees_master = $fees_master_data;
                }
                $fees_index_id = 1;
                foreach ($final_fees_master as $fees_master) {
                        $time = strtotime($session_end);
                        $dynamic_search_date = date("Y-m-d", strtotime("-1 month", $time));
                        /*=================OPTION TO SET THE FESS DURARTION START FROM ADMISSION DATE / FROM SESSION============================================*/
                        if ($feestartfrom_studentadmission == 1) {
                                if ($fees_master['fees_start_date'] < $student_Admission_date) {
                                        $start    = (new DateTime($student_Admission_date));
                                } else {
                                        $start    = (new DateTime($fees_master['fees_start_date']));
                                }
                        } else {
                                $start    = (new DateTime($fees_master['fees_start_date']));
                        }
                        /*=================OPTION TO SET THE FESS DURARTION START FROM ADMISSION DATE / FROM SESSION============================================*/
                        $end      = (new DateTime($session_end));
                        /*---------------------------CALCULATE THE DATE MONTHS BETWEEN FEES START DATE AND SEARCH DATE START HERE--------------------------------------------------------*/
                        $interval = DateInterval::createFromDateString('1 month');
                        $period_month   = new DatePeriod($start, $interval, $end);
                        /*---------------------------CALCULATE THE DATE  Quartes BETWEEN FEES START DATE AND SEARCH DATE START HERE--------------------------------------------------------*/
                        $qartesinterval = DateInterval::createFromDateString('3 month');
                        $period_qutore   = new DatePeriod($start, $qartesinterval, $end);
                        /*---------------------------CALCULATE THE DATE  Six Months Diffrence BETWEEN FEES START DATE AND SEARCH DATE START HERE--------------------------------------------------------*/
                        $half_year_interval = DateInterval::createFromDateString('6 month');
                        $half_yearly_period   = new DatePeriod($start, $half_year_interval, $end);
                        if (@$fees_master['duration'] == 'yearly') {
                                if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $searchDate, $student_id)) {
                                        if ($fees_master['fees_start_date'] < $student_Admission_date) {
                                                $next_yearly_duedate = $student_Admission_date;
                                        } else {
                                                $next_yearly_duedate = $fees_master['fees_start_date'];
                                        }
                                        if ($next_yearly_duedate <= $currentMonth) {
                                                $fees_master['fess_type'] = 'fess';
                                                $fees_master['next_due_date'] = $next_yearly_duedate;
                                                $fees_master['fees_index_id'] = $fees_index_id;
                                                $fees_master['late_fine'] = 0;
                                                array_push($next_upcomingDueDate, $fees_master);
                                                $fees_index_id++;
                                        }
                                }
                        }
                        if (@$fees_master['duration'] == 'one_time_without_admission') {
                                if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $searchDate, $student_id)) {
                                        if ($fees_master['fees_start_date'] < $student_Admission_date) {
                                                $next_yearly_duedate = $student_Admission_date;
                                        } else {
                                                $next_yearly_duedate = $fees_master['fees_start_date'];
                                        }

                                        if ($next_yearly_duedate <= $currentMonth) {
                                                $fees_master['fess_type'] = 'fess';
                                                $fees_master['next_due_date'] = $next_yearly_duedate;
                                                $fees_master['fees_index_id'] = $fees_index_id;
                                                $fees_master['late_fine'] = 0;
                                                array_push($next_upcomingDueDate, $fees_master);
                                                $fees_index_id++;
                                        }
                                }
                        }
                        if (@$fees_master['duration'] == 'monthly') {
                                foreach ($period_month as  $dt) {
                                        if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $dt->format("Y-m-d"), $student_id)) {
                                                $fees_due_date = $dt->format("Y-m-d");
                                                if (Date("Y-m-d") > $dt->format("Y-m-d")) {
                                                        $datetime1 = new DateTime($todayDate);
                                                        $datetime2 = new DateTime($fees_due_date);
                                                        $difference = $datetime1->diff($datetime2);
                                                        /*------No Of Months Diffrence-------*/
                                                        $months = $datetime2->diff($datetime1);
                                                        $howeverManyMonths = (($months->y) * 12) + ($months->m);

                                                        $nodays = $difference->days;
                                                        if ($latedata > 0) {
                                                                $fine_type = $latedata[0]['fine_type'];
                                                                $fine_amount = $latedata[0]['fine_amount'];
                                                                if ($fine_type == "one_time") {
                                                                        $fees_master['late_fine'] =  $fine_amount;
                                                                }
                                                                if ($fine_type == "per_day") {
                                                                        $fees_master['late_fine'] = $nodays * $fine_amount;
                                                                }
                                                                if ($fine_type == "per_month") {
                                                                        $fees_master['late_fine'] = $howeverManyMonths * $fine_amount;
                                                                }
                                                        }
                                                } else {

                                                        $fees_master['late_fine'] = 0;
                                                }
                                                $fees_master['fess_type'] = 'fess';
                                                $fees_master['next_due_date'] = $dt->format("Y-m-d");
                                                $fees_master['fees_index_id'] = $fees_index_id;
                                                array_push($next_upcomingDueDate, $fees_master);
                                                $fees_index_id++;
                                        }
                                }
                        }
                        if (@$fees_master['duration'] == 'quarterly') {
                                foreach ($period_qutore as $qutore_date) {
                                        $nextdate = $qutore_date->format("Y-m-d");
                                        $validate_date_quarter = date('Y-m-d', strtotime('+3 month', strtotime($nextdate)));
                                        if ($validate_date_quarter <= $session_end && $validate_date_quarter >= $fees_master['fees_start_date']) {
                                                if ($ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $nextdate, $student_id)) {

                                                        if (Date("Y-m-d") > $nextdate) {
                                                                $datetime1 = new DateTime($todayDate);
                                                                $datetime2 = new DateTime($nextdate);
                                                                $difference = $datetime1->diff($datetime2);
                                                                $nodays = $difference->days;
                                                                /*------No Of Months Diffrence-------*/
                                                                $months = $datetime2->diff($datetime1);
                                                                $howeverManyMonths = (($months->y) * 12) + ($months->m);
                                                                if ($latedata > 0) {
                                                                        $fine_type = $latedata[0]['fine_type'];
                                                                        $fine_amount = $latedata[0]['fine_amount'];
                                                                        if ($fine_type == "one_time") {
                                                                                $fees_master['late_fine'] =  $fine_amount;
                                                                        }
                                                                        if ($fine_type == "per_day") {
                                                                                $fees_master['late_fine'] = $nodays * $fine_amount;
                                                                        }
                                                                        if ($fine_type == "per_month") {
                                                                                $fees_master['late_fine'] = $howeverManyMonths * $fine_amount;
                                                                        }
                                                                }
                                                        } else {

                                                                $fees_master['late_fine'] = 0;
                                                        }
                                                        $fees_master['fess_type'] = 'fess';
                                                        $fees_master['next_due_date'] = $nextdate;
                                                        $fees_master['fees_index_id'] = $fees_index_id;
                                                        array_push($next_upcomingDueDate, $fees_master);
                                                        $fees_index_id++;
                                                }
                                        }
                                }
                        }
                        if (@$fees_master['duration'] == 'half_yearly') {
                                foreach ($half_yearly_period as $half_year_next_date) {
                                        $nextdate = $half_year_next_date->format("Y-m-d");
                                        if ($nextdate <= $session_end && $nextdate >= $fees_master['fees_start_date']) {
                                                if ( $ci->FeesCollectionModel->searchByfeesMaster($fees_master, $branchID, $nextdate, $student_id)) {

                                                        if ($todayDate > $nextdate) {
                                                                $datetime1 = new DateTime($todayDate);
                                                                $datetime2 = new DateTime($nextdate);
                                                                $difference = $datetime1->diff($datetime2);
                                                                $nodays = $difference->days;
                                                                /*------No Of Months Diffrence-------*/
                                                                $months = $datetime2->diff($datetime1);
                                                                $howeverManyMonths = (($months->y) * 12) + ($months->m);
                                                                if ($latedata > 0) {
                                                                        $fine_type = $latedata[0]['fine_type'];
                                                                        $fine_amount = $latedata[0]['fine_amount'];
                                                                        if ($fine_type == "one_time") {
                                                                                $fees_master['late_fine'] =  $fine_amount;
                                                                        }
                                                                        if ($fine_type == "per_day") {
                                                                                $fees_master['late_fine'] = $nodays * $fine_amount;
                                                                        }
                                                                        if ($fine_type == "per_month") {
                                                                                $fees_master['late_fine'] = $howeverManyMonths * $fine_amount;
                                                                        }
                                                                }
                                                        } else {

                                                                $fees_master['late_fine'] = 0;
                                                        }
                                                        $fees_master['next_due_date'] = $nextdate;
                                                        $fees_master['fess_type'] = 'fess';
                                                        $fees_master['fees_index_id'] = $fees_index_id;
                                                        array_push($next_upcomingDueDate, $fees_master);
                                                        $fees_index_id++;
                                                }
                                        }
                                }

                        }
                }


                return $next_upcomingDueDate;
        }

        public function checkfine($fine_type, $due_date, $school_id)
        {
                $ci = &get_instance();
                $ci->load->model('FeesCollectionModel');
                $paid_date = date('Y-m-d');
                return $ci->FeesCollectionModel->calculateFine($fine_type, $due_date, $paid_date, $school_id);
        }
}
