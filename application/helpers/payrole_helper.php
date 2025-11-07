<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
if (!defined('BASEPATH')) exit('No direct script access allowed');
class Payrole_helper
{
    public function __construct()
    {
    }

    public static function getStaffPayrole($month, $year, $staffID, $sessionID, $branchID)
    {
        $CI = get_instance();
        $CI->load->model('Staff_model');
        $CI->load->model('Student_model');
        $CI->load->model('FeesCollection_model');
        if ($staffData = $CI->Staff_model->getstaffData_byid($staffID)) {
            $date_info = strtotime("$year-$month-01");
            $day = date('d', $date_info);

            $date = date("F, Y", strtotime("$year-$month-01"));
            $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
            $day = date('d', $date_info);
            $month = date('m', $date_info);
            $month_name = date('F', mktime(0, 0, 0, $month, 1));
            $year = date('Y', $date_info);
            $data['month'] = $month_name;
            $data['year'] = $year;
            $month_year = date('Y-m');
            $generalsetting = $CI->Staff_model->getInoutsetting($branchID);
            if (empty($generalsetting)) {
                http_response_code('500');
                $arr = array('Status' => "Failed", "msg" => "Please set the In Out Time");
                echo json_encode($arr);
                exit;
            }
            $timestamp = strtotime($staffData[0]['date_of_joining']);
            $joining_day = date('d', $timestamp);
            if ($generalsetting[0]['salary_period'] == 'yes') {
                $salartTo = date('Y-m-d', strtotime('+1 month', strtotime("$year-$month-$joining_day")));
                $period = new DatePeriod(
                    new DateTime("$year-$month-$joining_day"),
                    new DateInterval('P1D'),
                    new DateTime($salartTo)
                );
            } else {
                $salartTo = date('Y-m-d', strtotime('+1 month', strtotime("$year-$month-01")));
                $period = new DatePeriod(
                    new DateTime("$year-$month-01"),
                    new DateInterval('P1D'),
                    new DateTime($salartTo)
                );
            }
            $total_monthlyTimewaste = 0;
            $total_monthlyWork = 0;
            $total_late = 0;
            $total_absentbybranch = 0;
            $total_absent = 0;
            $total_half_days = 0;
            $total_absents = 0;
            $total_overTime = 0;
            $perdayTotalwork = 0;
            $payroll_dedection =0;
            $payroll_allowances =0;
            $reportData = array();
            foreach ($period as $key => $val) {
                $attendance_date = $val->format('Y-m-d');
                $get_day = strtotime($attendance_date);
                $day = date('l', $get_day);
                $event_name = '';
                if ($office_shift = $CI->Staff_model->getstaffOfficeShift($staffData[0]['shift_id'])) {
                    $check_attendance = staff_attendance_monthly_value($attendance_date, $staffID, $branchID);
                    $check_in = '00:00';
                    $check_out = '00:00';
                    $luch_in = '00:00';
                    $luch_out = '00:00';
                    $tea_out = '00:00';
                    $tea_in = '00:00';
                    $perdayTotalwork = '00:00';
                    $in_time_late = '00:00';
                    $luch_break_late = '00:00';
                    $tea_break_late = '00:00';
                    $check_inbox_style = '';
                    $check_out_box_style = '';
                    $lunch_instyle = '';
                    $lunch_out_style = '';
                    $tea_in_style = '';
                    $tea_outstyle = '';
                    $perdayTime_waste = '--';
                    $over_timeData = '---';
                    $holiday_name = '---';
                    $leave_name = '---';
                    if ($check_attendance > 0) {

                        $attendance_data = staff_attendance_monthly_in_outData($attendance_date, $staffID, $branchID);
                        /*------------------------TIME CALCULATION---------------------------------*/
                        $checkintime = $attendance_data[0]['intime'];
                        // echo $checkintime;
                        $checkouttime = $attendance_data[0]['outtime'];
                        if ($checkintime == '') {
                            $checkintime = "00:00:00";
                        }
                        if ($checkouttime == '') {
                            $checkouttime = "00:00:00";
                        }
                        $checkinDateTime = new DateTime($checkintime);
                        $checkoutDateTime = new DateTime($checkouttime);
                        $timeDifference = $checkinDateTime->diff($checkoutDateTime);
                        $totalHours = $timeDifference->h + ($timeDifference->i / 60);
                        $totalMinute = $totalHours * 60;

                        $check_in = get_timeHour($checkintime);
                        $check_out = get_timeHour($checkouttime);
                        $luch_out = get_timeHour($attendance_data[0]['lunch_from']);
                        $luch_in = get_timeHour($attendance_data[0]['lunch_to']);
                        $tea_out = get_timeHour($attendance_data[0]['teabreak_from']);
                        $tea_in = get_timeHour($attendance_data[0]['teabreak_to']);
                        //$total_work= get_timeHour($attendance_data[0]['total_work']);
                        $check_inbox_style = 'check_in';
                        $check_out_box_style = 'check_out';
                        $lunch_instyle = 'lunch_in';
                        $lunch_out_style = 'lunch_out';
                        $tea_in_style = 'tea_in';
                        $tea_outstyle = 'tea_out';
                        $generalSettinginTime = change_time_format($generalsetting[0]['in_from']);
                        $generalSettingoutTime = change_time_format($generalsetting[0]['out_from']);
                        $check_in_data = get_timeDiffrence($attendance_date . $generalSettinginTime, $check_in, 0);
                        //print_r($check_in_data);exit;
                        if ($attendance_data[0]['outtime'] != '') {
                            $overtime_calculate = overtime_calculate("$attendance_date.$generalSettingoutTime", $attendance_data[0]['outtime'], 59);
                            //print_r($overtime_calculate);
                            $over_timeData = $overtime_calculate['badge'];
                            $total_overTime += $overtime_calculate['Total_overtime'];
                        }
                        //lunch break interval//
                        $lunch_startTime = change_time_format($generalsetting[0]['lunch_from']);
                        $lunch_endTime = change_time_format($generalsetting[0]['lunch_to']);
                        $lunch_interval = time_difference($lunch_startTime, $lunch_endTime);
                        //tea break interval//
                        $tea_startTime = change_time_format($generalsetting[0]['tea_break_from']);
                        $tea_endTime = change_time_format($generalsetting[0]['tea_break_to']);
                        $tea_interval = time_difference($tea_startTime, $tea_endTime);
                        //intime interval//
                        $in_startTime = change_time_format($generalsetting[0]['in_from']);
                        $in_endTime = change_time_format($generalsetting[0]['in_to']);
                        $intimeineterval = time_difference($in_startTime, $in_endTime);
                        //outtime interval//
                        $tea_startTime = change_time_format($generalsetting[0]['out_from']);
                        $tea_endTime = change_time_format($generalsetting[0]['out_to']);
                        $outtimeineterval = time_difference($tea_startTime, $tea_endTime);


                        $lunchBreak_data = get_lunchtimeDiffrence($attendance_data[0]['lunch_from'], $attendance_data[0]['lunch_to'], $lunch_interval);
                        $teaBreak_data = get_lunchtimeDiffrence($attendance_data[0]['teabreak_from'], $attendance_data[0]['teabreak_to'], $tea_interval);
                        // echo "<pre>";
                        // print_r($teaBreak_data);
                        $in_time_late = $check_in_data['badge'];
                        $luch_break_late = $lunchBreak_data['badge'];
                        $tea_break_late = $teaBreak_data['badge'];
                        // print_r($check_in_data);
                        $perdayTime_waste_total = $check_in_data['Totallate'] + $lunchBreak_data['Totallate'] + $teaBreak_data['Totallate'];
                        $perdayTime_waste = secondtohours($perdayTime_waste_total);
                        $perdayTotalwork = ($totalMinute - $perdayTime_waste_total);
                        // echo $perdayTotalwork;
                        // print_r();
                        $perdayTotalwork = totalworksecondtohours($perdayTotalwork);
                        // echo $perdayTotalwork;
                        $total_monthlyTimewaste += $perdayTime_waste_total;

                        $status = no_late_halfdays($check_in_data['Totallate'], $intimeineterval);
                        // print_r($status);
                        $statusattendance = late_halfdayAttendance($check_in_data['Totallate'], $intimeineterval);
                        if ($statusattendance == 'LATE') {
                            $total_late += 1;
                        } else if ($statusattendance == 'HALF') {
                            $total_half_days += 1;
                        }
                    } else {
                        //echo $attendance_date;exit;
                        $leave_date_chck = $CI->Staff_model->leave_date_check($branchID, $staffID, $attendance_date);
                        // print_r($leave_date_chck);
                        $holiday_date_check = $CI->Staff_model->holiday_date_check($branchID, $attendance_date, $sessionID);
                        $absent_date_check = $CI->Staff_model->getstaffAbsentDate($branchID, $staffID, $attendance_date);
                        if ($holiday_date_check) { // holiday
                            $event_name = $holiday_date_check[0]['holiday_title'];
                            $status = 'Holiday';
                            $holiday_name = $event_name;
                        } else if ($leave_date_chck) { // on leave
                            $ltype = $CI->Staff_model->leave_typedata($leave_date_chck[0]['leave_type_id']);
                            $event_name = $ltype[0]['type'];
                            $status = 'Leave';
                            $leave_name = $event_name;
                        } else if ($absent_date_check) {
                            $event_name = '';
                            $status = 'Absent';
                            $total_absentbybranch += 1;
                            $iattendance_date = strtotime($attendance_date);
                            $icurrent_date = strtotime(date('Y-m-d'));
                            $status = $status;
                            if ($iattendance_date <= $icurrent_date) {
                                $status = $status;
                            } else {
                                $status = '';
                            }
                            $idate_of_joining = strtotime($staffData[0]['date_of_joining']);
                            if ($idate_of_joining < $iattendance_date) {
                                $status = $status;
                            } else {
                                $status = '';
                            }
                        } 
                        else if(weekdaysoff($attendance_date, $branchID))
                        {
                            $status = 'Week Off';
                            $iattendance_date = strtotime($attendance_date);
                            $icurrent_date = strtotime(date('Y-m-d'));
                        }
                        else {
                            $event_name = '';
                            $status = 'Absent';
                            $total_absent += 1;
                            $iattendance_date = strtotime($attendance_date);
                            $icurrent_date = strtotime(date('Y-m-d'));
                            $status = $status;
                            if ($iattendance_date <= $icurrent_date) {
                                $status = $status;
                            } else {
                                $status = '';
                            }
                            $idate_of_joining = strtotime($staffData[0]['date_of_joining']);
                            if ($idate_of_joining < $iattendance_date) {
                                $status = $status;
                            } else {
                                $status = '';
                            }
                        }
                        $total_absents = $total_absentbybranch + $total_absent;
                    }
                    $reportData[] = array(
                        "day" => $day,
                        "date" => $attendance_date,
                        "status" => $status,
                        "In_Time" => $check_in,
                        "Out_Time" => $check_out,
                        "Late" => $in_time_late,
                        "Total_Work" => $perdayTotalwork,
                        "Lunch_out" => $luch_out,
                        "lunch_in" => $luch_in,
                        "Lunch_break_late" => $luch_break_late,
                        "Tea_Out" => $tea_out,
                        "Tea_In" => $tea_in,
                        "Tea_Late" => $tea_break_late,
                        "Time_waste" => $perdayTime_waste,
                        "OverTime" => $over_timeData,
                        'holiday_name' => $holiday_name,
                        'leave_name' => $leave_name
                    );
                } else {
                    $arr = array('Status' => "Failed", "msg" => "Please try again later");
                    echo json_encode($arr);
                    exit;
                }
            }
            $data['setting_lateabsent_day'] = $generalsetting[0]['late_absent_day'];
            $data['total_timewaste'] = secondtohours($total_monthlyTimewaste);
            $data['total_overtime'] = secondtohours($total_overTime);
            $data['no_of_absent'] = $total_absents;
            $data['total_half_day'] = $total_half_days;
            $data['total_late_day'] = $total_late;
            $user_details = $CI->HumanResource_model->fetchstaffpayroll($staffID,$year,$month,$branchID);
            $net_amount = $user_details['net_amount'];
            if($dedection_total=$CI->HumanResource_model->payroll_dedection($branchID,$staffID))
            {
                $payroll_dedection=$dedection_total;
            }
            if($allowances_total=$CI->HumanResource_model->payroll_allowances($branchID,$staffID))
            {
                $payroll_allowances=$allowances_total;
            }
            $per_day_price =  $net_amount / $daysInMonth;
            $half_day_price = ( $net_amount / $daysInMonth) / 2;
            $hourly_rate =  $net_amount / $daysInMonth / 8;
            $data['net_amount'] = $net_amount;
            $data['basic_salary'] = $user_details['basic_pay'];
            $data['per_day_salary'] = round($per_day_price);
            $data['halfday_salary'] = round($half_day_price);
            $data['hourly_salary'] = round($hourly_rate);
            $data['Total_Late_Absent'] = $total_late_absent =0; //intdiv($total_late, $generalsetting[0]['late_absent_day']);
            $data['Total_Fullday_Working'] = $total_fulldays = $daysInMonth - ($total_absents  +  $total_half_days + $total_late_absent);
            $data['Total_Fullday_Salary'] = $total_full_salary = round($total_fulldays * $per_day_price);
            $data['Total_halfday_Salary'] = $total_half_salary = round($total_half_days * $half_day_price);
            $data['Total_deduction'] = round((($total_absents + $total_late_absent) * $per_day_price) + ($total_half_days * $half_day_price )+$payroll_dedection);
            $data['payroll_dedection'] = round($payroll_dedection);
            $data['payroll_allowances'] = round($payroll_allowances);
            $data['Total_absent_dedection'] = round(($total_absents + $total_late_absent) * $per_day_price);
            $data['gross_salary'] = round($user_details['basic_pay']+$payroll_allowances);
            $overtime_hours = round($total_overTime / 60);
            $data['Total_overtime_Salary'] = $total_overtime_salary = round($hourly_rate * $overtime_hours);
            $data['Total_Payable_Amount'] = round($total_full_salary + $total_half_salary + $total_overtime_salary);
            $data['status'] =$user_details['status'];
            $data['payslip_id'] =$CI->HumanResource_model->getpayrollid($month, $year, $staffID, $sessionID, $branchID);;
            $alldata = array_merge($staffData[0],$data);
            return $alldata;

        } else {
            $arr = array('Status' => "Failed", "msg" => "no data found");
            echo json_encode($arr);
            exit;
        }
    }
    public static function getStaffPayroleByMonth($month, $year, $staffID, $sessionID, $branchID)
    {
        $CI = get_instance();
        $CI->load->model('HumanResource_model');
       if ($staffData = $CI->HumanResource_model->checkpayrollStatusByMonths($month, $year, $staffID, $sessionID, $branchID)) {
            return true;
       }else{
           return false;
       }    

    }
}
