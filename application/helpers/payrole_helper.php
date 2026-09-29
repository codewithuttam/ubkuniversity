<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
class Payrole_helper
{
    public function __construct()
    {
    }

    public static function getStaffPayrole($month, $year, $staffID, $sessionID, $branchID)
    {
        $CI = get_instance();
        $CI->load->model('AttendaceModel');
        $CI->load->model('AttendancePenaltyModel');
        $CI->load->library('AttendanceService');
       // if ($staffData = $CI->StaffModel->getstaffData_byid($staffID)) {

            // Same calculation + attendance_summary rebuild the monthly report
            // generator runs, so payroll never reads a stale/missing cache row.
            $attendance = $CI->attendanceservice->refreshMonthlyAttendance((int) $staffID, (int) $branchID, (int) $month, (int) $year);
            $penalties = $CI->AttendancePenaltyModel->getByStaffMonth((int) $branchID, (int) $staffID, (int) $month, (int) $year);

            $presents = (float) $attendance['present_days'];
            $absents = (float) $attendance['absent_days'];
            $leaves_count = (float) $attendance['paid_leave_days'] + (float) $attendance['unpaid_leave_days'];
            $unpaid_leave_days = (float) $attendance['unpaid_leave_days'];
            $total_penalty_days = (float) $attendance['penalty_days'];
            $not_employed_days = (int) $attendance['not_employed_days'];

            $holidays_count = $CI->AttendaceModel->getHolidayDaysCountForMonth($branchID, $sessionID, $month, $year);

            $payroll_allowances=0;
            $payroll_dedection=0;
            // Existing per-day policy: monthly amount / calendar days (week-offs and
            // holidays are paid days, so only LOP/penalty/non-employed days deduct).
            $daysInMonth = (int) $attendance['calendar_days'];
            $user_details = $CI->HumanResourceModel->fetchstaffpayroll($staffID,$year,$month,$branchID);
            $net_amount = $user_details['net_amount'];
            if($dedection_total=$CI->HumanResourceModel->payroll_dedection($branchID,$staffID))
            {
                $payroll_dedection=$dedection_total;
            }
            if($allowances_total=$CI->HumanResourceModel->payroll_allowances($branchID,$staffID))
            {
                $payroll_allowances=$allowances_total;
            }
            $per_day_price =  $net_amount / $daysInMonth;
            $total_absent_deduction=$absents * $per_day_price;
            $total_penalty_deduction = $total_penalty_days * $per_day_price;
            $total_unpaid_leave_deduction = $unpaid_leave_days * $per_day_price;
            // Days before joining / after leaving are not attendance days, so they are
            // not absent - but they are not paid either.
            $total_not_employed_deduction = $not_employed_days * $per_day_price;
            $total_deduction=$payroll_dedection+$total_absent_deduction+$total_penalty_deduction+$total_unpaid_leave_deduction+$total_not_employed_deduction;
            $lop_days = $absents + $unpaid_leave_days;
            $data=[
                "id"=> $staffID,
                "net_amount"=> $net_amount,
                "full_name"=> $user_details['full_name'],
                "basic_salary"=> $user_details['basic_pay'],
                'Total_Fullday_Working'=>$presents,
                "no_of_absent"=>$absents,
                "Total_absent_dedection"=> round($total_absent_deduction),
                "penalties"=> $penalties,
                "total_penalty_days"=> $total_penalty_days,
                "Total_penalty_dedection"=> round($total_penalty_deduction),
                "unpaid_leave_days"=> $unpaid_leave_days,
                "Total_unpaid_leave_dedection"=> round($total_unpaid_leave_deduction),
                "not_employed_days"=> $not_employed_days,
                "Total_not_employed_dedection"=> round($total_not_employed_deduction),
                "total_working_days"=> (int) $attendance['working_days'],
                "lop_days"=> $lop_days,
                "payable_days"=> $daysInMonth - $not_employed_days - $lop_days - $total_penalty_days,
                "Total_deduction"=> round($total_deduction),
                "month"=> date('F', mktime(0, 0, 0, $month, 1)),
                "year"=> $year,
                "payroll_dedection"=>$payroll_dedection,
                "payroll_allowances"=> $payroll_allowances,
                "gross_salary"=>  round($user_details['basic_pay']+$payroll_allowances),
                "Total_Payable_Amount"=>  round($user_details['basic_pay']+$payroll_allowances-$total_deduction),
                'status' =>$user_details['status'],
                "holidays_count"=>$holidays_count,
                "leaves_count"=>$leaves_count,
                "payslip_id" =>$CI->HumanResourceModel->getpayrollid($month, $year, $staffID, $sessionID, $branchID)
            ];
            return $data;

        //}
    }
    public static function getStaffPayroleByMonth($month, $year, $staffID, $sessionID, $branchID)
    {
        $CI = get_instance();
        $CI->load->model('HumanResourceModel');
       if ($staffData = $CI->HumanResourceModel->checkpayrollStatusByMonths($month, $year, $staffID, $sessionID, $branchID)) {
            return true;
       }else{
           return false;
       }

    }
}
