<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/

if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
if (!function_exists('getRandomPassword')) {

    function getRandomPassword(
        $chars_min = 6,
        $chars_max = 6,
        $use_upper_case = false,
        $include_numbers = true,
        $include_special_chars = false
    ) {
        // Base charset
        $charset = 'abcdefghijklmnopqrstuvwxyz';

        if ($use_upper_case) {
            $charset .= 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        }

        if ($include_numbers) {
            $charset .= '0123456789';
        }

        if ($include_special_chars) {
            $charset .= '!@#$%^&*()-_=+';
        }

        // Safety check
        if ($chars_min > $chars_max) {
            throw new InvalidArgumentException('Minimum length cannot be greater than maximum length.');
        }

        if (empty($charset)) {
            throw new InvalidArgumentException('Character set cannot be empty.');
        }

        // Secure random length
        $password_length = random_int($chars_min, $chars_max);

        $password = '';
        $charset_length = strlen($charset) - 1;

        // Generate password
        for ($i = 0; $i < $password_length; $i++) {
            $index = random_int(0, $charset_length);
            $password .= $charset[$index];
        }

        return $password;
    }
}
if (!function_exists('genrateGraphData')) {
	function genrateGraphData($data, $label)
	{
		$labels = array();
		$graph_value = array();
		foreach ($data as $val) {
			/// print_r($val);
			array_push($labels, date('D', strtotime($val['date'])));
			array_push($graph_value, $val['admission_enquiry']);
		}
		return array('labels' => $labels, 'datasets' => [array('data' => $graph_value)]);
	}
}
if (!function_exists('genrateGraphDataCommon')) {
	function genrateGraphDataCommon($data, $label)
	{
		$labels = array();
		$graph_value = array();
		foreach ($data as $key => $val) {
			/// print_r($val);
			array_push($labels, date('D', strtotime($val['date'])));
			array_push($graph_value, $val['total_amount']);
		}
		return array('labels' => $labels, 'datasets' => [array('data' => $graph_value)]);
	}
}

if (!function_exists('genrateGraphDataforfeescollection')) {
	function genrateGraphDataforfeescollection($data, $label)
	{
		$labels = array();
		$graph_value = array();
		foreach ($data as $key => $val) {
			$monthName = date('M', mktime(0, 0, 0, $val['month'], 1));
			array_push($labels, $monthName);
			array_push($graph_value, $val['total_amnount']);
		}
		return array('labels' => $labels, 'datasets' => [array('data' => $graph_value)]);
	}
}

if (!function_exists('genratevsgraph')) {
	function genratevsgraph($data, $label1, $label2)
	{
		$labels = array();
		$issue_data = array();
		$return_data = array();

		foreach ($data as $key => $val) {
			$monthName = date('M', mktime(0, 0, 0, $val['month'], 1));
			array_push($labels, $monthName);
			array_push($issue_data, $val['issue_books']);
			array_push($return_data, $val['return_books']);
		}
		$datasets = [
			[
				'type' => 'bar',
				'label' => $label1,
				'backgroundColor' => '#66BB6A',
				'data' => $issue_data,
				'borderColor' => 'white',
				'borderWidth' => 2,
			],
			[
				'type' => 'bar',
				'label' => $label2,
				'backgroundColor' => '#ff0000',
				'data' => $return_data,
			],
		];

		return [
			'labels' => $labels,
			'datasets' => $datasets,
		];
	}
}
if (!function_exists('genratevsgraphApp')) {
	function genratevsgraphApp($data, $label1, $label2)
	{
		$final_return = array();
		$labels = array();
		$income = 0;
		$expense = 0;

		foreach ($data as $key => $val) {
			$monthName = date('M', mktime(0, 0, 0, $val['month'], 1));
			$income = $val['issue_books'];
			$expense = $val['return_books'];

			$datasets = [
				[
					'spacing' => 2,
					'label' => $monthName,
					'value' => $income,
					'borderWidth' => 2,
					'labelWidth' => 30,
					'frontColor' => '#177AD5',
					'labelTextStyle' => array('color' => '#808080')
				],
				[

					// 'label' => $monthName,
					'frontColor' => '#ED6665',
					'value' => $expense,

				],
			];
			array_push($final_return, $datasets);
		}
		return $final_return;
	}
}

if (!function_exists('genratevsgraphweelky')) {
	function genratevsgraphweelky($data, $label1, $label2)
	{
		$labels = array();
		$issue_data = array();
		$return_data = array();

		foreach ($data as $val) {
			array_push($labels, date('D', strtotime($val['date'])));
			array_push($issue_data, $val['issue_books']);
			array_push($return_data, $val['return_books']);
		}
		$datasets = [
			[
				'type' => 'bar',
				'label' => $label1,
				'backgroundColor' => '#66BB6A',
				'data' => $issue_data,
				'borderColor' => 'white',
				'borderWidth' => 2,
			],
			[
				'type' => 'bar',
				'label' => $label2,
				'backgroundColor' => '#ff0000',
				'data' => $return_data,
			],
		];

		return [
			'labels' => $labels,
			'datasets' => $datasets,
		];
	}
}



if (!function_exists('transactionreceiptNumber')) {
	function transactionreceiptNumber($branchID)
	{
		$ci = get_instance();
		$ci->load->model('CommonModel');
		$str_result = '0123456789';
		$random_str = substr(str_shuffle($str_result), 0, 8);
		$receipt_info = $ci->CommonModel->fetch_all_table_new('settings', array('fk_branchID' => $branchID));
		return  $receipt_info[0]['trans_id_prefix'] . '/' . $random_str . '/' . date('d-m-Y');
		//return $receipt_settings;
	}
}
if (!function_exists('voucherNumber')) {
	function voucherNumber($branchID)
	{
		$CI = get_instance();
		$CI->load->model('CommonModel');
		$str_result = '0123456789';
		$random_str = substr(str_shuffle($str_result), 0, 8);
		$receipt_info = $CI->CommonModel->fetch_all_table_new('settings', array('fk_branchID' => $branchID));
		return  $receipt_info[0]['trans_id_prefix'] . '/' . $random_str . '/' . date('d-m-Y');
	}
}

if (!function_exists('generateBarcode')) {

    function generateBarcode()
    {
        // Generate 12 random digits securely
        $digits = '';

        for ($i = 0; $i < 12; $i++) {
            $digits .= random_int(0, 9);
        }

        // Convert string to array of integers
        $numbers = array_map('intval', str_split($digits));

        // Calculate checksum (EAN-13 logic)
        $even_sum = 0;
        $odd_sum  = 0;

        foreach ($numbers as $index => $num) {
            if ($index % 2 == 0) {
            $odd_sum += $num;   // positions 1,3,5...
            } else {
                $even_sum += $num;  // positions 2,4,6...
            }
        }

        $total_sum = ($even_sum * 3) + $odd_sum;

        // Next multiple of 10
        $next_ten = ceil($total_sum / 10) * 10;

        // Check digit
        $check_digit = $next_ten - $total_sum;

        // Final barcode (13 digits)
        return $digits . $check_digit;
    }
}

if (!function_exists('getmenuandsubmenu_ofbranch')) {
	function getmenuandsubmenu_ofbranch($branchID)
	{
		$labels = array();
		$graph_value = array();
		$CI = get_instance();
		$menu_data =  $CI->MenuModel->getMenuList();
		foreach ($menu_data as  $menu) {
			if ($sub_menu_data = $CI->MenuModel->getSubmenulist($menu['menu_id'])) {
				foreach ($sub_menu_data as $sub_menu) {
					array_push($menu_data, $sub_menu);
				}
			}
		}
		return array('labels' => $labels, 'datasets' => array('data' => $graph_value));
	}
}

if (!function_exists('genratedonatforadmin')) {
	function genratedonatforadmin($data, $colors)
	{
		$labels = array_keys($data[0]);
		$graph_values = array_values($data[0]);
		$graph_values = array_map(function ($value) {
			return number_format($value, 1);
		}, $graph_values);
		return [
			'labels' => $labels,
			'datasets' => [
				[
					'data' => $graph_values,
					'backgroundColor' => $colors,
					'borderColor' => $colors,
					'borderWidth' => 1,
				],
			],
		];
	}
}

if (!function_exists('genratePieChartforadmin')) {
	function genratePieChartforadmin($data, $colors)
	{
		$labels = array_keys($data);
		$values = array_values($data);

		$graph_values = array_map(function ($value) {
			return $value;
		}, $values);

		$backgroundColor = [];
		$colorIndex = 0;

		foreach ($values as $value) {
			$backgroundColor[] = $colors[$colorIndex];
			$colorIndex++;
			if ($colorIndex >= count($colors)) {
				$colorIndex = 0;
			}
		}

		return [
			'labels' => $labels,
			'datasets' => [
				[
					'data' => $graph_values,
					'backgroundColor' => $backgroundColor,
					'borderWidth' => 1,
					'hoverOffset' => 4,
					'borderRadius' => 8,
					'spacing' => 1,
				],
			],
		];
	}
}
if (!function_exists('genratePieChartforadminApp')) {
	function genratePieChartforadminApp($data, $colors)
	{
		$result = [];
		$dataValues = array_values($data);
		foreach ($dataValues as $key => $value) {
			$value = floatval($value);
			$result[] = [
				'value' => $value,
				'color' => $colors[$key % count($colors)],
				'label' => array_keys($data)[$key],
			];
		}
		return $result;
	}
}
if (!function_exists('genrateBarChart')) {
	function genrateBarChart($data, $label)
	{
		$labels = array();
		$issue_data = array();
		$return_data = array();

		foreach ($data as $key => $val) {
			$monthName = date('M', mktime(0, 0, 0, $val['month'], 1));
			array_push($labels, $monthName);
			array_push($return_data, $val['amount']);
		}
		$datasets = [
			[
				'type' => 'bar',
				'label' => $label,
				'backgroundColor' => 'rgb(75, 192, 192)',
				'data' => $return_data,
				'borderColor' => 'white',
				'borderWidth' => 2,
			]
		];

		return [
			'labels' => $labels,
			'datasets' => $datasets,
		];
	}
}
if (!function_exists('staff_attendance_monthly_value')) {
	// user_attendance_monthly_value
	function staff_attendance_monthly_value($attendance_date, $staffID, $branchID)
	{
		$CI = get_instance();
		//echo 1111; exit;
		$CI->load->model('StaffModel');
		$get_data = $CI->StaffModel->getstaffAttendencecount($attendance_date, $staffID, $branchID);
		// if($get_data > 0): $get_data = true; else: $get_data = false; endif;
		return $get_data;
	}
}

if (!function_exists('getnew_Admission_Number')) {
	function getnew_Admission_Number($branchID)
	{
		$CI = get_instance();
		$CI->load->model('GeneralSettingModel');

		if ($data = $CI->GeneralSettingModel->getlastaddmissionNumber($branchID)) {
			//print_r($data);exit;
			$admissionNumber = @explode('/', $data);
			$newnumber = @$admissionNumber[1] + 1;
			if ($prefix =  $CI->GeneralSettingModel->getadmissionPrefix($branchID)) {
				$currentYear = date('Y');
				$newAdmissionNumber = $prefix->admission_prefix . '/' . $newnumber . '/' . $currentYear;
				return $newAdmissionNumber;
			} else {
				return false;
			}
		} else {
			if ($prefix =  $CI->GeneralSettingModel->getadmissionPrefix($branchID)) {
				$currentYear = date('Y');
				$newAdmissionNumber = $prefix->admission_prefix . '/' . $prefix->admission_no_prefix . '/' . $currentYear;
				//echo $newAdmissionNumber;exit;
				return $newAdmissionNumber;
			} else {
				return false;
			}
		}
	}
}
if (!function_exists('getnew_invoice_Number')) {
	function getnew_invoice_Number($branchID, $type)
	{
		$CI = get_instance();
		$CI->load->model('AccountsModel');

		if ($data = $CI->AccountsModel->getlastinvoiceNumber($branchID, $type)) {
			// echo $data;exit;
			$admissionNumber = @explode('/', $data);
			// print_r($admissionNumber); exit;
			$newnumber = @$admissionNumber[3] + 1;
			if ($prefix =  $CI->AccountsModel->getcompanyInitial($branchID)) {
				$currentYear = date('Y');
				$newAdmissionNumber = $prefix[0]['initial_name'] . '/GST/' . $currentYear . '/' . $newnumber;
				return $newAdmissionNumber;
			} else {
				return false;
			}
		} else {
			if ($prefix =  $CI->AccountsModel->getcompanyInitial($branchID)) {
				$currentYear = date('Y');
				$newAdmissionNumber = $prefix[0]['initial_name'] . '/GST/' . $currentYear . '/' . '1';
				//echo $newAdmissionNumber;exit;
				return $newAdmissionNumber;
			} else {
				return false;
			}
		}
	}
}
if (!function_exists('whatsapp_notify')) {
	function whatsapp_notify($branchID, $type)
	{
		$CI = get_instance();
		$CI->load->model('CommonModel');

		if ($data = $CI->AccountsModel->getlastinvoiceNumber($branchID, $type)) {
			// echo $data;exit;
			$admissionNumber = @explode('/', $data);
			// print_r($admissionNumber); exit;
			$newnumber = @$admissionNumber[3] + 1;
			if ($prefix =  $CI->AccountsModel->getcompanyInitial($branchID)) {
				$currentYear = date('Y');
				$newAdmissionNumber = $prefix[0]['initial_name'] . '/GST/' . $currentYear . '/' . $newnumber;
				return $newAdmissionNumber;
			} else {
				return false;
			}
		} else {
			if ($prefix =  $CI->AccountsModel->getcompanyInitial($branchID)) {
				$currentYear = date('Y');
				$newAdmissionNumber = $prefix[0]['initial_name'] . '/GST/' . $currentYear . '/' . '1';
				//echo $newAdmissionNumber;exit;
				return $newAdmissionNumber;
			} else {
				return false;
			}
		}
	}
}
if (!function_exists('receiptNumber')) {
    function receiptNumber($branchID)
    {
        $CI = get_instance();

        $CI->load->model('CommonModel');
        $CI->load->model('GeneralSettingModel');

        $receipt_info = $CI->CommonModel->fetch_all_table_new(
            'fee_receipt_info',
            array('fk_branchID' => $branchID)
        );

        $prefix = trim($receipt_info[0]['receipt_prefix'] ?? 'RC');
        $start_number = trim($receipt_info[0]['recipt_start_number'] ?? '0001');

        if ($prefix === '') {
            return false;
        }

        $lastReceiptNumber = $CI->GeneralSettingModel
            ->getlastreceiptNumber($branchID);

        if (!empty($lastReceiptNumber)) {
            $lastReceiptNumber = trim($lastReceiptNumber);

            if (preg_match('/(\d+)$/', $lastReceiptNumber, $matches)) {
                $numberPart = $matches[1];
                $newNumber = (int) $numberPart + 1;

                $formattedNumber = str_pad(
                    (string) $newNumber,
                    strlen($numberPart),
                    '0',
                    STR_PAD_LEFT
                );

                return $prefix . $formattedNumber;
            }
        }

        return $prefix . $start_number;
    }
}
if (!function_exists('student_attendance_monthly_value')) {
	// user_attendance_monthly_value
	function student_attendance_monthly_value($attendance_date, $student_session_ID, $branchID)
	{
		$CI = get_instance();
		$CI->load->model('AttendaceModel');
		$get_data = $CI->AttendaceModel->getstudentAttendencecount($attendance_date, $student_session_ID, $branchID);
		if ($get_data > 0) : $get_data = 1;
		else : $get_data = 0;
		endif;
		return $get_data;
	}
}
if (!function_exists('student_attendance_monthly_in_outData')) {
	function student_attendance_monthly_in_outData($attendance_date, $student_session_ID, $branchID)
	{

		$CI = get_instance();
		$CI->load->model('AttendaceModel');
		$get_data = $CI->AttendaceModel->getstaffAttendence($attendance_date, $student_session_ID, $branchID);
		//print_r($get_data);
		return $get_data;
	}
}

if (!function_exists('staff_attendance_monthly_in_outData')) {
	function staff_attendance_monthly_in_outData($attendance_date, $staffID, $branchID)
	{

		$CI = get_instance();
		$CI->load->model('StaffModel');
		if ($get_data = $CI->StaffModel->getstaffAttendence($attendance_date, $staffID, $branchID)) {
			return $get_data;
		} else {
			return null;
		}
		//print_r($get_data);
	}
}
if (!function_exists('get_timeHour')) {
	function get_timeHour($date_time)
	{
		if ($date_time != '') {
			//	$convertDateTime =date_create($date_time);
			$timesteamp = strtotime($date_time);
			return date("h:i a", $timesteamp);
		} else {
			return '---';
		}
	}
}
if (!function_exists('get_timeDiffrence')) {
	function get_timeDiffrence($start_date_time, $end_Date_time, $interval_time)
	{
		//echo $start_date_time."===============".$end_Date_time;exit;

		//$checkinTime = date_create($start_date_time);
		//$expected_time = date_create($end_Date_time);

		$checkinTime = new DateTime($start_date_time);
		$expected_time = new DateTime($end_Date_time);
		if ($checkinTime < $expected_time) {
			return  array(
				'badge' => 'Good',
				'Totallate' => 0
			);
		} else {
			$interval_teaBreakTime = date_diff($checkinTime, $expected_time);
			$hours   = $interval_teaBreakTime->format('%h');
			$minutes = $interval_teaBreakTime->format('%i');
			$total_mins = ($hours * 60) + $minutes;
			if ($total_mins > $interval_time) {
				return  array(
					'badge' => ($hours . ' h ' . $minutes . ' m'),
					'Totallate' => $total_mins
				);
			} else {
				return  array(
					'badge' => 'Good',
					'Totallate' => 0
				);
			}
		}
	}
}
if (!function_exists('overtime_calculate')) {
	function overtime_calculate($start_date_time, $end_Date_time, $interval_time)
	{
		$start_date = date_create($start_date_time);
		$end_date = date_create($end_Date_time);
		$interval_teaBreakTime = date_diff($start_date, $end_date);
		$hours   = $interval_teaBreakTime->format('%h');
		$minutes = $interval_teaBreakTime->format('%i');
		$total_mins = ($hours * 60) + $minutes;
		if ($total_mins > $interval_time) {
			return  array(
				'badge' => $teaBreakLate = $hours . ' h ' . $minutes . ' m',
				'Total_overtime' => $total_mins
			);
		} else {
			return  array(
				'badge' => $teaBreakLate = 'No Over Time',
				'Total_overtime' => 0
			);
		}
	}
}
if (!function_exists('change_time_format')) {
	function change_time_format($time)
	{
		$dateTime = new DateTime($time);
		$formattedTime = $dateTime->format("H:i:s");
		return $formattedTime;
	}
}

if (!function_exists('time_difference')) {
	function time_difference($startime, $endtime)
	{
		$startDateTime = new DateTime($startime);
		$endDateTime = new DateTime($endtime);
		$interval = $startDateTime->diff($endDateTime);
		return  ($interval->h * 60) + $interval->i;

	}
}

if (!function_exists('get_lunchtimeDiffrence')) {
	function get_lunchtimeDiffrence($start_date_time, $end_Date_time, $interval_time)
	{
		$start_date = date_create($start_date_time);

		$end_date = date_create($end_Date_time);
		$interval_teaBreakTime = date_diff($start_date, $end_date);
		$hours   = $interval_teaBreakTime->format('%h');
		$minutes = $interval_teaBreakTime->format('%i');
		$total_mins = ($hours * 60) + $minutes;
		if ($total_mins > $interval_time) {
			$remaining_minutes = ($total_mins - $interval_time);
			$hours = floor($remaining_minutes / 60);
			$minutes = $remaining_minutes % 60;

			return  array(
				'badge' => $hours . ' h ' . $minutes . ' m',
				'Totallate' => $remaining_minutes
			);
		} else {
			return  array(
				'badge' => 'Good',
				'Totallate' => 0
			);
		}
	}
}

if (!function_exists('secondtohours')) {
	function secondtohours($seconds)
	{
		if ($seconds > 0) {
			return gmdate("H", $seconds * 60) . ' h ' . gmdate("i", $seconds * 60) . ' m';
		} else {
			return 0;
		}
	}
}

if (!function_exists('totalworksecondtohours')) {
	function totalworksecondtohours($seconds)
	{
		if ($seconds > 0) {
			return gmdate("H", ((int) $seconds * 60)) . ' h' . gmdate("i", ((int)$seconds * 60)) . ' m';
		}
	}
}

if (!function_exists('no_late_halfdays')) {
	function no_late_halfdays($checkinlate_time_mins, $intimeineterval)
	{
		if ($checkinlate_time_mins <= $intimeineterval || $checkinlate_time_mins >= 60) {
			return 'PRESENT';
		} elseif ($checkinlate_time_mins > $intimeineterval && $checkinlate_time_mins <= 60) {
			return 'LATE';
		} elseif ($checkinlate_time_mins > 60) {
			return 'HALF';
		}
	}
}

if (!function_exists('no_late_halfdaysstudent')) {
	function no_late_halfdaysstudent($checkinlate_time_mins, $intimeineterval)
	{
		// echo $checkinlate_time_mins;echo $intimeineterval;
		if ($checkinlate_time_mins <= $intimeineterval || $checkinlate_time_mins >= 60) {
			return 'PRESENT';
		} else if ($checkinlate_time_mins > $intimeineterval && $checkinlate_time_mins <= 60) {
			return 'LATE';
		}
	}
}

if (!function_exists('late_halfdayAttendance')) {
	function late_halfdayAttendance($checkinlate_time_mins, $intimeineterval)
	{
		if ($checkinlate_time_mins > $intimeineterval && $checkinlate_time_mins <= 60) {
			return 'LATE';
		} elseif ($checkinlate_time_mins > 60) {
			return 'HALF';
		}
	}
}
if (!function_exists('late_halfdayAttendanceStudent')) {
	function late_halfdayAttendanceStudent($checkinlate_time_mins, $intimeineterval)
	{
		if ($checkinlate_time_mins > $intimeineterval && $checkinlate_time_mins <= 60) {
			return 'LATE';
		}
	}
}
if (!function_exists('weekdaysoff')) {
	function weekdaysoff($attedance_date, $branchID)
	{
		$CI = get_instance();
		$CI->load->model('AttendaceModel');
		$timestamp = strtotime($attedance_date);
		$attendance_days = date('l', $timestamp);
		$data = $CI->AttendaceModel->weekly_off_days($branchID);
		$weekdays = $data->weekly_off;
		$weekdays_arr = json_decode($weekdays, true);
		if(in_array($attendance_days, $weekdays_arr)) {
			return true;
		} else {
			return false;
		}
	}
}
if (!function_exists('checkHolidays')) {
	function checkHolidays($branchID, $attedance_date)
	{
		$CI = get_instance();
		$CI->load->model('AttendaceModel');
		$timestamp = strtotime($attedance_date);
		$attendance_days = date('l', $timestamp);
		$holidaylist = $CI->AttendaceModel->getholidaylist($branchID);
		foreach ($holidaylist as $holiday) {

			$attedance_date = date('Y-m-d', strtotime($attedance_date));
			//echo $paymentDate; // echos today! 
			$holiddayDateBegin = date('Y-m-d', strtotime($holiday['start_date']));
			$holidayDateEnd = date('Y-m-d', strtotime($holiday['end_date']));

			if (($attedance_date >= $holiddayDateBegin) && ($attedance_date <= $holidayDateEnd)) {
				return $holiday;
			}
			// return $holiday;
		}
	}
}
if (!function_exists('checkEmployeeLeave')) {
	function checkEmployeeLeave($branchID, $attedance_date, $employee_id)
	{
		$CI = get_instance();
		$CI->load->model('StaffModel');
		$timestamp = strtotime($attedance_date);
		$attendance_days = date('l', $timestamp);
		$leavelist = $CI->StaffModel->getleaveDetails($branchID, $employee_id);
		foreach ($leavelist as $leave) {

			$attedance_date = date('Y-m-d', strtotime($attedance_date));
			$leaveDateBegin = date('Y-m-d', strtotime($leave['leave_from']));
			$leaveDateEnd = date('Y-m-d', strtotime($leave['leave_to']));
			if (($attedance_date >= $leaveDateBegin) && ($attedance_date <= $leaveDateEnd)) {
				return $leave;
			}
			// return $holiday;
		}
	}
}
if (!function_exists('weekDayOff')) {
	function weekDayOff($branchID, $start, $realEnd)
	{
		$CI = get_instance();
		$CI->load->model('GeneralSettingModel');
		$getweekoff = $CI->GeneralSettingModel->getweekoff($branchID);
		$format = 'Y-m-d';
		$weekoffBranch =  json_decode($getweekoff[0]['weekly_off'], true); //["Sunday","Saturday"];
		$array_weekoff = array();
		$interval = new DateInterval('P1D');
		$realEnd = new DateTime($realEnd);
		$realEnd->add($interval);
		$period = new DatePeriod(new DateTime($start), $interval, $realEnd);
		foreach ($period as $date) {
			$dayname = date('l', strtotime($date->format($format)));
			if (in_array($dayname, $weekoffBranch)) {
				$array_weekoff[] = $date->format($format);
			}
		}
		return $array_weekoff;
	}
}
if (!function_exists('isweekDayOff')) {
	function isweekDayOff($branchID, $date)
	{
		//return true;
		$CI = get_instance();
		$CI->load->model('GeneralSettingModel');
		$getweekoff = $CI->GeneralSettingModel->getweekoff($branchID);
		$format = 'Y-m-d';
		$weekoffBranch =  json_decode($getweekoff[0]['weekly_off'], true);
		$dayname = date('l', strtotime($date));
		if (in_array($dayname, $weekoffBranch)) {
			return true;
		} else {
			return false;
		}
	}
}
if (!function_exists('collect_payment')) {
	function collect_payment($adminData, $admin_id, $fk_branchID, $params, $discount_amount, $data)
	{
		//return true;
		$CI = get_instance();
		$CI->load->model('SuperAdminModel');
		$receipt_date = new DateTime($params['receipt_date']);
		$formatted_date = $receipt_date->format('m/y');
		$rand = random_int(1000, 9999);
		$receipt_no = "UBK/INV/" . $rand . "/" . $formatted_date;
		$insert_array = array(
			'fk_admin_id' => $admin_id,
			'fk_branchID' =>  $fk_branchID,
			'receipt_date' => $params['receipt_date'],
			'receipt_no' =>$receipt_no,
			'discount' => !empty($params['discount']) ? (int) $params['discount'] : 0,
			'main_amount' => $params['main_amount'],
			'payment_amount' => !empty($params['amount']) ? $params['amount'] : '',
			'notes' => !empty($params['notes']) ? $params['notes'] : '',
			'attachment' => !empty($params['attchement']) ? $params['attchement'] : '',
			'next_due_date' => isset($params['next_due_date']) && !empty($params['next_due_date']) ? $params['next_due_date'] : '',
			'payment_mode' => $params['payment_type'],
			'client_transaction_id' => $params['client_transaction_id'],  
			'status' => 'paid',
		);

		if ($adminData && $adminData[0]['fk_state_id'] == 28) {
			$cgst = $discount_amount * 0.09;
			$sgst = $discount_amount * 0.09;
			$grand_total = $discount_amount + $cgst + $sgst;

			$insert_array['cgst'] = $cgst;
			$insert_array['sgst'] = $sgst;
			$insert_array['gst_type'] = 'in_state';
			$insert_array['grand_total'] = $grand_total;
		} else {
			$igst = $discount_amount * 0.18;
			$grand_total = $discount_amount + $igst;

			$insert_array['igst'] = $igst;
			$insert_array['gst_type'] = 'out_state';
			$insert_array['grand_total'] = $grand_total;
		}
		if ($CI->SuperAdminModel->paymonthlyBill($insert_array, $data)) {
			 $invoice_data = array_merge(['admin' => $adminData[0]], ['total_payment' => $insert_array], ['monthly_payments' => $data]);
		 	 send_invoice($invoice_data);
			 return  true;
				} else {
			return false;
		}
	}
}
function send_invoice($invoice_data)
{
	$CI = get_instance();
	$CI->load->helper('Generate_pdf_helper');
	$CI->load->helper('Email_helper');
	$CI->load->helper('Number_to_words_helper');
   try {
			$monthly_pays = '';
			$i = 1;
			foreach ($invoice_data['monthly_payments'] as $payment) {
				$date = new DateTime($payment['payment_month']);
				$payment_date = $date->format('F, Y');
				$monthly_pays .= '
								<tr>
									<td class="center">' . $i . '</td>
									<td>' . $payment_date . '</td>
									<td class="center">997331</td>
									<td class="center">1 Month</td>
									<td class="right">&#8377;' . $payment['amount'] . '</td>
									<td class="center">Month</td>
									<td class="right">&#8377;' . $payment['amount'] . '</td>
								</tr>';
				$i++;
			}

			if (isset($invoice_data['total_payment']['igst']) && !empty($invoice_data['total_payment']['igst'])) {
				$gst = '<tr>
							<td colspan="6" class="total-section">OUT PUT IGST (INTEGRATED TAX)</td>
							<td class="right">&#8377;' . $invoice_data['total_payment']['igst'] . '</td>
						</tr>';
			} else {
				$gst = '<tr>
							<td colspan="6" class="total-section">OUT PUT CGST (CENTRAL TAX)</td>
							<td class="right">&#8377;' . $invoice_data['total_payment']['cgst'] . '</td>
						</tr>
						<tr>
							<td colspan="6" class="total-section">OUTPUT SGST (STATE TAX)</td>
							<td class="right">&#8377;' . $invoice_data['total_payment']['sgst'] . '</td>
						</tr>';
			}

			$round_off = round($invoice_data['total_payment']['grand_total']) - $invoice_data['total_payment']['grand_total'];

			if ($invoice_data['total_payment']['gst_type'] === 'in_state') {
				$tax_amount = $invoice_data['total_payment']['cgst'] + $invoice_data['total_payment']['sgst'];
				$tax_breakdown = '<div class="tax-breakdown">
						<table class="tax-table">
							<thead>
								<tr>
									<th rowspan="2">HSN/SAC</th>
									<th rowspan="2">Taxable Value</th>
									<th colspan="2">CGST</th>
									<th colspan="2">SGST/UTGST</th>
									<th rowspan="2">Total Tax Amount</th>
								</tr>
								<tr>
									<th>Rate</th>
									<th>Amount</th>
									<th>Rate</th>
									<th>Amount</th>
								</tr>
							</thead>
							<tbody>
								<tr>
									<td>997331</td>
									<td>&#8377;' . $invoice_data['total_payment']['payment_amount'] . '</td>
									<td>9%</td>
									<td>&#8377;' . $invoice_data['total_payment']['cgst'] . '</td>
									<td>9%</td>
									<td>&#8377;' . $invoice_data['total_payment']['sgst'] . '</td>
									<td style="font-weight: bold;">&#8377;' . $tax_amount . '</td>
								</tr>
								
							</tbody>
						</table>
					</div>';
			} else {
				$tax_amount = $invoice_data['total_payment']['igst'];
				$tax_breakdown = '<div class="tax-breakdown">
					<table class="tax-table">
							<thead>
								<tr>
									<th rowspan="2">HSN/SAC</th>
									<th rowspan="2">Taxable Value</th>
									<th colspan="2">IGST</th>
									<th rowspan="2">Total Tax Amount</th>
								</tr>
								<tr>
									<th>Rate</th>
									<th>Amount</th>
								</tr>
							</thead>
							<tbody>
								<tr>
									<td>997331</td>
									<td>&#8377;' . $invoice_data['total_payment']['payment_amount'] . '</td>
									<td>18%</td>
									<td>&#8377;' . $invoice_data['total_payment']['igst'] . '</td>
									<td style="font-weight: bold;">&#8377;' . $tax_amount . '</td>
								</tr>
								
							</tbody>
						</table>
					</div>';
			}

			$numbers_to_words_helper = new Number_to_words_helper();

			$tax_amnt_parts = explode('.', (string)$tax_amount);
			$tax_whole = $tax_amnt_parts[0];
			@$tax_fraction = $tax_amnt_parts[1] != 0 ? $tax_amnt_parts[1] : null;

			$tax_amnt_in_words = $numbers_to_words_helper->indianCurrencyWords((int)$tax_whole) . " Rupees" . ($tax_fraction ? " and " . $numbers_to_words_helper->indianCurrencyWords((int)$tax_fraction) . " Paise" : '');

			$html = '<!DOCTYPE html>
			<html lang="en">
			<head>
				<meta charset="UTF-8">
				<meta name="viewport" content="width=device-width, initial-scale=1.0">
				<title>Invoice - UBK INFOTECH PVT LTD</title>
				<style>
					body {
						font-family: "DejaVu Sans", sans-serif;
						font-size: 8px;
						line-height: 1.2;
						margin: 0;
						padding: 0;
						box-sizing: border-box;
					}
					
					.invoice-container {
						/* max-width: 800px; */
						margin: 0 auto;
						border: 1px solid #000;
					}
					
					.invoice-header {
						text-align: center;
						font-size: 15px;
						font-weight: bold;
						padding: 5px;
						border-bottom: 1px solid #000;
					}
					
					.company-info {
						/* display: flex; */
						border-bottom: 1px solid #000;
					}
					
					.company-details {
						padding: 5px;
						border-right: 1px solid #000;
					}
					
					.invoice-details {
						flex: 1;
						/* padding: 5px; */
					}
					
					.buyer-info {
						/* display: flex; */
						/* border-bottom: 1px solid #000; */
					}
					
					.buyer-details {
						flex: 2;
						padding: 5px;
						width: 51.625%;
						border-right: 1px solid #000;
					}
					
					.terms-condition {
						flex: 1.671;
						padding: 5px;
						text-align: center;
						font-weight: bold;
						vertical-align: top;
					}
					
					.items-table {
						width: 100%;
						border-collapse: collapse;
						border-left: none;
						border-right: none;
					}
					
					.items-table th,
					.items-table td {
						border: 1px solid #000;
						padding: 8px;
						text-align: left;
					}
					
					.items-table th:first-child,
					.items-table td:first-child {
						border-left: none;
					}
					
					.items-table th:last-child,
					.items-table td:last-child {
						border-right: none;
					}
					
					.items-table th {
						background-color: #f0f0f0;
						font-weight: bold;
						text-align: center;
					}
					
					.items-table .center {
						text-align: center;
					}
					
					.items-table .right {
						text-align: right;
					}
					
					.total-section {
						text-align: right;
						padding-right: 8px;
					}
					
					.amount-words {
						padding: 5px;
						margin-top: 0;
					}
					
					.tax-breakdown {
						margin-top: 10px;
					}
					
					.tax-table {
						width: 100%;
						border-collapse: collapse;
						margin-top: 10px;
						border-left: none;
						border-right: none;
					}
					
					.tax-table th,
					.tax-table td {
						border: 1px solid #000;
						padding: 5px;
						text-align: center;
					}
					
					.tax-table th:first-child,
					.tax-table td:first-child {
						border-left: none;
					}
					
					.tax-table th:last-child,
					.tax-table td:last-child {
						border-right: none;
					}
					
					.tax-table th {
						background-color: #f0f0f0;
					}
					
					.tax-words {
						margin-top: 10px;
						padding: 5px;
					}
					
					.footer-section {
						margin-top: 15px;
					} 
					
					.bank-details {
						flex: 1;
						padding: 5px;
					}
					
					.company-signature {
						flex: 1;
						padding: 5px;
						text-align: right;
					}
					
					.declaration {
						padding: 5px;
						border-top: 1px solid #000;
						border-bottom: 1px solid #000;
					}
					
					.jurisdiction {
						text-align: center;
						margin-top: 10px;
						font-weight: bold;
					}
					
					.computer-generated {
						text-align: center;
						margin-top: 5px;
						font-size: 10px;
					}
				</style>
			</head>
			<body>
				<div class="invoice-container">
					<!-- Invoice Header -->
					<div class="invoice-header">
						INVOICE
					</div>

					<!-- Company Info and Invoice Details -->
					<!-- <div class="company-info"> -->
						<table style="width: 100%; font-size: 10px; border-collapse: collapse;line-height:15px">
						<!-- <div class="company-details" style="display: inline-block;width: 50%;"> -->
							<tr>
								<td style="border-bottom: 1px solid #000; border-right: 1px solid #000; border-collapse: collapse; padding: 5px;width: 50%;">
							<strong>UBK INFOTECH PVT LTD</strong><br>
							191,Debinibas Road, 2nd Floor,Near Bogola Mandir,Metijheel Kolkata-700074<br>
							PH: 6200938310/8617758895<br>
							E-Mail: info@ubkinfotech.com<br>
							GSTIN/UIN: 19AACCU7698D1ZT<br>
							State Name: West Bengal, Code: 19<br>
							CIN: U72900WB2021PTC242955
						</td>
						<!-- <div class="invoice-details" style="display: inline-block;"> -->
							<td style="border-bottom: 1px solid #000;border-collapse: collapse;padding: 5px;">
							<table style="width: 100%; font-size: 10px;">
								<tr>
									<td><strong>Invoice No.</strong></td>
									<td><strong>Dated</strong></td>
								</tr>
								<tr>
									<td>' . $invoice_data["total_payment"]["receipt_no"] . '</td>
									<td>' . $invoice_data["total_payment"]["receipt_date"] . '</td>
								</tr>
								<tr>
									<td><strong>Note</strong></td>
									<td><strong>Mode/Terms of Payment</strong></td>
								</tr>
								<tr>
									<td>' . $invoice_data["total_payment"]["notes"] . '</td>
									<td>' . $invoice_data["total_payment"]["payment_mode"] . '</td>
								</tr>
								<tr>
									<td><strong>Reference No. & Date</strong></td>
									<td><strong>Dated</strong></td>
								</tr>
								<tr>
									<td></td>
									<td></td>
								</tr>
							</table>
							</td>
						</tr>
					</table>

					<!-- Buyer Info and Terms -->
					<!-- <div class="buyer-info"> -->
						<table style="width: 100%; font-size: 10px; border-collapse: collapse;line-height:15px">
						<!-- <div class="buyer-details" style="display: inline-block;width: 50%;"> -->
							<tr>
							<td style="border-bottom: 1px solid #000;border-right: 1px solid #000; border-collapse: collapse;padding: 5px;width: 50%;">
							<strong>Buyer (Bill to)</strong><br>
							Name: ' . $invoice_data["admin"]["name"] . '<br>
							PH: ' . $invoice_data["admin"]["phone"] . '<br>
							Email: ' . $invoice_data["admin"]["email_id"] . '<br>
							GSTIN/UIN: ' . $invoice_data["admin"]["gstin"] . '<br>
							City Name: ' . $invoice_data["admin"]["location"] . '
							</td>
						<!-- <div class="terms-condition" style="display: inline-block;"> -->
							<td style="border-bottom: 1px solid #000; border-collapse: collapse;padding: 5px; text-align: start; vertical-align: top;font-weight: bold;">Terms & Condition</td>
							</tr>
					</table>
					
					<!-- Items Table -->
					<table class="items-table">
						<thead>
							<tr>
								<th>SI No.</th>
								<th>Description</th>
								<th>HSN/SAC</th>
								<th>Month</th>
								<th>Rate</th>
								<th>per</th>
								<th>Amount (Incl. of Tax)</th>
							</tr>
						</thead>
						<tbody>
							' . $monthly_pays . '
							<tr>
								<td colspan="6" class="total-section"><strong>TOTAL</strong></td>
								<td class="right"><strong>&#8377;' . $invoice_data['total_payment']['main_amount'] . '</strong></td>
							</tr>
							<tr>
								<td colspan="6" class="total-section">DISCOUNT</td>
								<td class="right">-' . $invoice_data['total_payment']['discount'] . '&#8377;</td>
							</tr>
							"' . $gst . '"
							<tr>
								<td colspan="6" class="total-section">ROUND OFF</td>
								<td class="right">' . round($round_off, 2) . '&#8377;</td>
							</tr>
							<tr>
								<td colspan="6" class="total-section"><strong>GRAND TOTAL</strong></td>
								<td class="right"><strong>&#8377;' . round($invoice_data['total_payment']['grand_total']) . '</strong></td>
							</tr>
						</tbody>
					</table>
					
					<!-- Amount in Words -->
					<div class="amount-words">
						Total Amount (in words):<strong> ' . ucwords($numbers_to_words_helper->indianCurrencyWords(round($invoice_data['total_payment']['grand_total']))) . ' Rupees Only </strong>
					</div>
					
					<!-- Tax Breakdown -->
					' . $tax_breakdown . '
					
					<!-- Tax Amount in Words -->
					<div class="tax-words">
						TAX Amount (in words):<strong> ' . ucwords($tax_amnt_in_words) . ' Only </strong> 
					</div>
					
					<!-- Footer Section -->
					<!-- <div class="footer-section"> -->
						<table style="width: 100%; font-size: 10px; border-collapse: collapse;line-height:15px">
						<!-- <div class="bank-details" style="display: inline-block;width: 80%;"> -->
							<tr>
								<td style="width: 50%;padding: 5px;">
							<strong>Company&apos;s bank Details</strong><br>
							Bank Name &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: STATE BANK OF INDIA<br>
							A/C No &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;:
							39856263832<br>
							Branch &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;:
							CALCUTTA AIRPORT<br>
							IFSC Code &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: SBIN0003029<br>
							<strong>Company&apos;s PAN &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: AACCU7698D</strong>
						</td>
						<td style="text-align: right;padding: 5px;">
							<strong>UBK INFOTECH PVT LTD</strong><br><br><br><br>
							<strong>Authority Signature</strong>
						</td>
					</tr>
					</table>
					
					<!-- Declaration -->
					<div class="declaration">
						<strong>Declaration</strong><br>
						We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.
					</div>
					
					<!-- Jurisdiction -->
					<div class="jurisdiction">
						SUBJECT TO KOLKATA JURISDICTION
					</div>
					
					<!-- Computer Generated -->
					<div class="computer-generated">
						This is a Computer Generated Invoice
					</div>
				</div>
			</body>
			</html>';

			$generate_pdf_helper = new Generate_pdf_helper();
			$email_helper = new Email_helper();
			$save_path = "uploads/invoice/";
			$file_name = str_replace('/', '', $invoice_data["total_payment"]["receipt_no"]) . ".pdf";
			$file = $generate_pdf_helper->html_to_pdf($html, $save_path, $file_name);

			$email_body = '<!DOCTYPE html>
						   <html>
						   		<body style="font-family: Arial, sans-serif; color: #333; line-height: 1.6;">
									<p>Dear '.$invoice_data['admin']['first_name'].' '.$invoice_data['admin']['last_name'].',</p>

									<p>
										Please find attached the invoice <strong>' . $invoice_data['total_payment']['receipt_no'] . '</strong> dated 
										<strong>' . $invoice_data["total_payment"]["receipt_date"] . '</strong> for the total amount of <strong>&#8377;' . round($invoice_data['total_payment']['grand_total']) . '</strong>.
									</p>

									<p>
										Let us know if you have any questions.<br>
										Thank you for your continued support.
									</p>

									<br>

									<p>
										Best regards,<br>
										<strong>UBK INFOTECH PVT LTD</strong><br>
										&#128222; 6200938310 / 8617756695<br>
										✉️ <a href="mailto:info@ubkinfotech.com">info@ubkinfotech.com</a>
									</p>
								</body>
								</html>
								';

			$email_data = [
				'from_email' => 'noreply@ubkerp.com',
				'from_name' => 'UBK INFOTECH PVT LTD',
				'to_email' => $invoice_data['admin']['email_id'],
				'to_name' => $invoice_data['admin']['name'],
				'subject' => 'Invoice ' . $invoice_data['total_payment']['receipt_no'] . ' - ₹' . round($invoice_data['total_payment']['grand_total']),
				'html_body' => $email_body,
				'attachment_path' => $file['file_path'],
				'attachment_name' => $file['file_name']
			];
			$data = $email_helper->send_email_with_attachment($email_data);
			if ($data['success']) {
				return true;
			} else {
				return false;
			}
			// echo json_encode($arr);
		} catch (Exception $e) {
			// http_response_code('401');
			return false;
		}
}

function sendWhatsapp($branchID,$msg,$guardian_phone)
{
	    
 	     $branch_id=md5($branchID);
         $url= "https://automessage.in/api/sendWhatsappMessageAPI_erp";
          $ch = curl_init($url);
            $data = [
                "chatId" => $branch_id,
                "content_no" => $guardian_phone,
                "message" => $msg
            ];
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($data),
                CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_SSL_VERIFYPEER => false, // <--- ignore SSL
                CURLOPT_SSL_VERIFYHOST => false, // <--- ignore SSL
            ]);
            $response = curl_exec($ch);
            echo $response;
	   
}
	
function sendSms($msg,$guardian_phone,$student_name,$dtNow)
{
       $message=urlencode($msg);
       $url = "http://sms.hspsms.com/sendSMS?username=goMyS2022&message=$message&sendername=UBKInf&smstype=TRANS&numbers=$guardian_phone&apikey=42394669-2a8b-401c-9218-8a1ba223f07c";
       $curl = curl_init($url);
       curl_setopt($curl, CURLOPT_URL, $url);
       curl_setopt($curl, CURLOPT_HEADER, false);
       curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
       $response = curl_exec($curl);
       echo $response;
       curl_close($curl);
}
	
