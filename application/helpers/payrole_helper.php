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
        $CI->load->model('AttendanceSummaryModel');
       // if ($staffData = $CI->StaffModel->getstaffData_byid($staffID)) {

            // Fast path: attendance_summary + attendance_penalties are kept in sync by
            // AttendanceService on every /attendance/process or /rebuild-summary call,
            // so payroll can read the cache instead of recomputing day-by-day.
            $summary = $CI->AttendanceSummaryModel->getByStaffMonth((int) $branchID, (int) $staffID, (int) $month, (int) $year);
            $penalties = $CI->AttendancePenaltyModel->getByStaffMonth((int) $branchID, (int) $staffID, (int) $month, (int) $year);

            if ($summary !== null) {
                $presents = (float) $summary['present_days'];
                $absents = (float) $summary['absent_days'];
                $leaves_count = (float) $summary['paid_leave_days'] + (float) $summary['unpaid_leave_days'];
                $unpaid_leave_days = (float) $summary['unpaid_leave_days'];
                $total_penalty_days = (float) $summary['penalty_days'];
            } else {
                // No summary built yet for this staff/month (e.g. predates the attendance
                // module) - fall back to the live recompute so payroll still works.
                $attendanceData = $CI->AttendaceModel->getAttendenceReporforPayroll($staffID, $branchID, $month, $year, $sessionID);
                $presents = $attendanceData['presents'];
                $absents = $attendanceData['absents'];
                $leaves_count = $attendanceData['leaves'];
                $unpaid_leave_days = 0;
                $total_penalty_days = 0;
            }

            $holidays_count = $CI->AttendaceModel->getHolidayDaysCountForMonth($branchID, $sessionID, $month, $year);

            $payroll_allowances=0;
            $payroll_dedection=0;
            $daysInMonth =  date('t', strtotime("$year-$month-01"));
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
            $total_deduction=$payroll_dedection+$total_absent_deduction+$total_penalty_deduction+$total_unpaid_leave_deduction;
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
