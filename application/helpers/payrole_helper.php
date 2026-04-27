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
       // if ($staffData = $CI->StaffModel->getstaffData_byid($staffID)) {
           
           $attendanceData = $CI->AttendaceModel->getAttendenceReporforPayroll($staffID, $branchID, $month, $year, $sessionID);
            $presents = $attendanceData['presents'];
            $absents = $attendanceData['absents'];
            $holidays_count = $attendanceData['holidays'];
            $leaves_count = $attendanceData['leaves'];
            $payroll_allowances=0;
            $payroll_dedection=0;
            $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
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
            $total_deduction=$payroll_dedection+$total_absent_deduction;
            $data=[
                "id"=> $staffID,
                "net_amount"=> $net_amount,
                "full_name"=> $user_details['full_name'],
                "basic_salary"=> $user_details['basic_pay'],
                'Total_Fullday_Working'=>$presents,
                "no_of_absent"=>$absents,
                "Total_absent_dedection"=> round($total_absent_deduction),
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
