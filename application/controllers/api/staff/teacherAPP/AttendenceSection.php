<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';
class AttendenceSection extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->objOfJwt = new CreatorJwt();
		//date_default_timezone_set("Asia/Kolkata");
		$this->load->model('Staff_model');
		$this->load->model('Common_model');
		$this->load->model('Academy_model');
		$this->load->model('Attendace_model');
		$this->load->model('Student_model');
		$this->load->helper('main_helper');
		$this->load->helper('notification_helper');
		//header('Access-Control-Allow-Origin: *');
		//header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
		//header('Access-Control-Max-Age: 1000');
		//header('Access-Control-Allow-Headers: Content-Type, authorization, X-Requested-With');
	}

	public function getclassDropdownforTeacher()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$staffID = $jwtData['ID'];
				$branchID = $jwtData['branchID'];
				if ($data = $this->Academy_model->classDropdownaccordingTeacher($branchID, $staffID)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data,);
				} else {
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function getsectionDropdownforTeacher()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$branchID = $jwtData['branchID'];
				$teacherID = $jwtData['ID'];
				$classID = $this->input->get('class_id');
				if ($section_details = $this->Academy_model->searchsectionoftheClassTeacher($teacherID, $classID, $branchID)) {
					$arr = array('Status' => "Success", 'data' => $section_details, "msg" => "section found");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "No section found");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function getsectionDropdown()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$branchID = $jwtData['branchID'];
				$teacherID = $jwtData['ID'];
				$classID = $this->input->get('class_id');
				if ($section_details = $this->Academy_model->searchsectionoftheClass($classID, $branchID)) {
					$arr = array('Status' => "Success", 'data' => $section_details, "msg" => "section found");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "No section found");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}


	public function studentdetailsforTeacher()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {

			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$branchID = $jwtData['branchID'];
				$params   = json_decode(file_get_contents('php://input'), true);
				$section_id = $params['section_id'];
				$class_id = $params['class_id'];
				$student_details = $this->Student_model->studentdetailsTeacher($section_id, $class_id);
				if (!empty($student_details)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $student_details, "msg" => "here is the Students detail");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "No student found");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function getAttendenceReportofstaffApp()
	{
			//echo 1111; exit;
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$staffID = $jwtData['ID'];
				//echo $staffID;exit;
				$branchID = $jwtData['branchID'];
				$month = $this->input->get('month');
				$year = $this->input->get('year');
				$sessionID = $this->input->get('session_id');
				//echo $sessionID;exit;
				if (empty($year) || empty($month) || empty($staffID) || empty($sessionID)) {
					$arr = array('Status' => "Failed", "msg" => "Please enter all required field");
					echo json_encode($arr);
					exit;
				} else {
					if ($staffData = $this->Staff_model->getstaffData_byid($staffID)) {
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
						$data['staffData'] = $staffData;
						$month_year = date('Y-m');
						$generalsetting = $this->Staff_model->getInoutsetting($branchID);
						if (empty($generalsetting)) {
							$arr = array('Status' => "Failed", "msg" => "Please try again later");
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
						$reportData = array();
						foreach ($period as $key => $val) {
							$attendance_date = $val->format('Y-m-d');
							$get_day = strtotime($attendance_date);
							$day = date('l', $get_day);
							$event_name = '';
							if ($office_shift = $this->Staff_model->getstaffOfficeShift($staffData[0]['shift_id'])) {
								/*
								if ($day == 'Monday') {
									if ($office_shift[0]['monday_in_time'] == '') {
										$in_time = '00:00:00';
										$out_time = '00:00:00';
									} else {
										$in_time = $office_shift[0]['monday_in_time'];
										$out_time = $office_shift[0]['monday_out_time'];
									}
								} else if ($day == 'Tuesday') {
									if ($office_shift[0]['tuesday_in_time'] == '') {
										$in_time = '00:00:00';
										$out_time = '00:00:00';
									} else {
										$in_time = $office_shift[0]['tuesday_in_time'];
										$out_time = $office_shift[0]['tuesday_out_time'];
									}
								} else if ($day == 'Wednesday') {
									if ($office_shift[0]['wednesday_in_time'] == '') {
										$in_time = '00:00:00';
										$out_time = '00:00:00';
									} else {
										$in_time = $office_shift[0]['wednesday_in_time'];
										$out_time = $office_shift[0]['wednesday_out_time'];
									}
								} else if ($day == 'Thursday') {
									if ($office_shift[0]['thursday_in_time'] == '') {
										$in_time = '00:00:00';
										$out_time = '00:00:00';
									} else {
										$in_time = $office_shift[0]['thursday_in_time'];
										$out_time = $office_shift[0]['thursday_out_time'];
									}
								} else if ($day == 'Friday') {
									if ($office_shift[0]['friday_in_time'] == '') {
										$in_time = '00:00:00';
										$out_time = '00:00:00';
									} else {
										$in_time = $office_shift[0]['friday_in_time'];
										$out_time = $office_shift[0]['friday_out_time'];
									}
								} else if ($day == 'Saturday') {
									if ($office_shift[0]['saturday_in_time'] == '') {
										$in_time = '00:00:00';
										$out_time = '00:00:00';
									} else {
										$in_time = $office_shift[0]['saturday_in_time'];
										$out_time = $office_shift[0]['saturday_out_time'];
									}
								} else if ($day == 'Sunday') {
									if ($office_shift[0]['sunday_in_time'] == '') {
										$in_time = '00:00:00';
										$out_time = '00:00:00';
										// $holiday_name = 'Sunday';
									} else {
										$in_time = $office_shift[0]['sunday_in_time'];
										$out_time = $office_shift[0]['sunday_out_time'];
									}
								}
								*/
								$check_attendance = staff_attendance_monthly_value($attendance_date, $staffID, $branchID);
								//echo 'attendance_date=========='.$attendance_date.'============='.$check_attendance."<br>";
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
								//echo $check_attendance;
								if ($check_attendance > 0) {

									$attendance_data = staff_attendance_monthly_in_outData($attendance_date, $staffID, $branchID);
									/*------------------------TIME CALCULATION---------------------------------*/
									$checkintime = $attendance_data[0]['intime'];
									// echo $checkintime;
									$checkouttime = $attendance_data[0]['outtime'];


									if ($checkintime == '') {
										$checkintime = "00:00:00";
									}
									else{
										$checkinDateTime = new DateTime($checkintime);
											$check_in = get_timeHour($checkintime);
									}
									if ($checkintime == '') {
										$checkouttime = "00:00:00";
									}
									else{
                                     $checkoutDateTime = new DateTime($checkouttime);
									  $check_out = get_timeHour($checkouttime);
									}

									
									$timeDifference = $checkinDateTime->diff($checkoutDateTime);
									$totalHours = $timeDifference->h + ($timeDifference->i / 60);
									$totalMinute = $totalHours * 60;

								//	$check_in = get_timeHour($checkintime);
									//$check_out = get_timeHour($checkouttime);

									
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
									$leave_date_chck = $this->Staff_model->leave_date_check($branchID, $staffID, $attendance_date);
									$holiday_date_check = $this->Staff_model->holiday_date_check($branchID, $attendance_date, $sessionID);
									$absent_date_check = $this->Staff_model->getstaffAbsentDate($branchID, $staffID, $attendance_date);
									if ($holiday_date_check) {
										$event_name = $holiday_date_check[0]['holiday_title'];
										$status = 'Holiday';
										$holiday_name = $event_name;
									} else if ($leave_date_chck) { // on leave
										$ltype = $this->Staff_model->leave_typedata($leave_date_chck[0]['leave_type_id']);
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
									} else {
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
						//exit;
						$data['report'] = $reportData;
						$data['setting_lateabsent_day'] = $generalsetting[0]['late_absent_day'];

						$data['total_timewaste'] = secondtohours($total_monthlyTimewaste);
						$data['total_overtime'] = secondtohours($total_overTime);
						$data['no_of_absent'] = $total_absents;
						$data['total_half_day'] = $total_half_days;
						$data['total_late_day'] = $total_late;
						//salary calculation//
						$user_details =  $this->Staff_model->getstaffdetails3($staffID, $branchID);
						$basic_salary = @$user_details[0]['net_amount'];
						$per_day_price = @$user_details[0]['net_amount'] / 30;
						$half_day_price = (@$user_details[0]['net_amount'] / 30) / 2;
						$hourly_rate = @$user_details[0]['net_amount'] / 30 / 8;
						$data['basic_salary'] = $basic_salary;
						$data['per_day_salary'] = round($per_day_price);
						$data['halfday_salary'] = round($half_day_price);
						$data['hourly_salary'] = round($hourly_rate);
						//echo $generalsetting[0]['late_absent_day'];exit;
						if (
							!empty($generalsetting[0]['late_absent_day'])
							&& $generalsetting[0]['late_absent_day'] != NULL
							&& $generalsetting[0]['late_absent_day'] != 0
						) {
							$data['Total_Late_Absent'] = $total_late_absent = intdiv($total_late, $generalsetting[0]['late_absent_day']);
						} else {
							$total_late_absent = 0;
						}
						$data['Total_Fullday_Working'] = $total_fulldays = 30 - ($total_absents  +  $total_half_days + $total_late_absent);
						$data['Total_Fullday_Salary'] = $total_full_salary = round($total_fulldays * $per_day_price);
						$data['Total_halfday_Salary'] = $total_half_salary = round($total_half_days * $half_day_price);

						$overtime_hours = round($total_overTime / 60);
						$data['Total_overtime_Salary'] = $total_overtime_salary = round($hourly_rate * $overtime_hours);
						$data['Total_Payable_Amount'] = round($total_full_salary + $total_half_salary + $total_overtime_salary);
						$arr = array('Status' => "Success", 'data' => $data);
					} else {
						$arr = array('Status' => "Failed", "msg" => "no data found");
						echo json_encode($arr);
						exit;
					}
				}

				//$data['assttendenceData'] = $this->Attendace_model->getstaffDetailsbyID($staffID);


			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
		echo json_encode($arr);
	}

	public function getAttendenceReportofstaffAppNepal()
	{
			// echo 1111; exit;
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$staffID = $jwtData['ID'];
				//echo $staffID;exit;
				$branchID = $jwtData['branchID'];
				$month = $this->input->get('startDate');
				$year = $this->input->get('endDate');
				$sessionID = $this->input->get('session_id');
				$start = new DateTime($month);
				$end = new DateTime($year);
				$end->modify('+1 day');
				//echo $sessionID;exit;
				if (empty($year) || empty($month) || empty($staffID) || empty($sessionID)) {
					$arr = array('Status' => "Failed", "msg" => "Please enter all required field");
					echo json_encode($arr);
					exit;
				} else {
					if ($staffData = $this->Staff_model->getstaffData_byid($staffID)) {
						$date_info = strtotime("$year-$month-01");
						$day = date('d', $date_info);

						$date = date("F, Y", strtotime("$year-$month-01"));
						// $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
						$day = date('d', $date_info);
						// $month = date('m', $date_info);
						// $month_name = date('F', mktime(0, 0, 0, $month, 1));
						// $year = date('Y', $date_info);
						$data['startDate'] = $month;
						$data['endDate'] = $year;
						$data['staffData'] = $staffData;
						$month_year = date('Y-m');
						$generalsetting = $this->Staff_model->getInoutsetting($branchID);
						if (empty($generalsetting)) {
							$arr = array('Status' => "Failed", "msg" => "Please try again later");
							echo json_encode($arr);
							exit;
						}
						$timestamp = strtotime($staffData[0]['date_of_joining']);
						$joining_day = date('d', $timestamp);
						// if ($generalsetting[0]['salary_period'] == 'yes') {
						// 	$salartTo = date('Y-m-d', strtotime('+1 month', strtotime("$year-$month-$joining_day")));
						// 	$period = new DatePeriod(
						// 		new DateTime("$year-$month-$joining_day"),
						// 		new DateInterval('P1D'),
						// 		new DateTime($salartTo)
						// 	);
						// } else {
							$salartTo = date('Y-m-d', strtotime('+1 month', strtotime("$year-$month-01")));
							$interval = new DateInterval('P1D');
							$period = new DatePeriod($start, $interval, $end);
						// }
						$total_monthlyTimewaste = 0;
						$total_monthlyWork = 0;
						$total_late = 0;
						$total_absentbybranch = 0;
						$total_absent = 0;
						$total_half_days = 0;
						$total_absents = 0;
						$total_overTime = 0;
						$perdayTotalwork = 0;
						$reportData = array();
						foreach ($period as $key => $val) {
							$attendance_date = $val->format('Y-m-d');
							$get_day = strtotime($attendance_date);
							$day = date('l', $get_day);
							$event_name = '';
							if ($office_shift = $this->Staff_model->getstaffOfficeShift($staffData[0]['shift_id'])) {
								if ($day == 'Monday') {
									if ($office_shift[0]['monday_in_time'] == '') {
										$in_time = '00:00:00';
										$out_time = '00:00:00';
									} else {
										$in_time = $office_shift[0]['monday_in_time'];
										$out_time = $office_shift[0]['monday_out_time'];
									}
								} else if ($day == 'Tuesday') {
									if ($office_shift[0]['tuesday_in_time'] == '') {
										$in_time = '00:00:00';
										$out_time = '00:00:00';
									} else {
										$in_time = $office_shift[0]['tuesday_in_time'];
										$out_time = $office_shift[0]['tuesday_out_time'];
									}
								} else if ($day == 'Wednesday') {
									if ($office_shift[0]['wednesday_in_time'] == '') {
										$in_time = '00:00:00';
										$out_time = '00:00:00';
									} else {
										$in_time = $office_shift[0]['wednesday_in_time'];
										$out_time = $office_shift[0]['wednesday_out_time'];
									}
								} else if ($day == 'Thursday') {
									if ($office_shift[0]['thursday_in_time'] == '') {
										$in_time = '00:00:00';
										$out_time = '00:00:00';
									} else {
										$in_time = $office_shift[0]['thursday_in_time'];
										$out_time = $office_shift[0]['thursday_out_time'];
									}
								} else if ($day == 'Friday') {
									if ($office_shift[0]['friday_in_time'] == '') {
										$in_time = '00:00:00';
										$out_time = '00:00:00';
									} else {
										$in_time = $office_shift[0]['friday_in_time'];
										$out_time = $office_shift[0]['friday_out_time'];
									}
								} else if ($day == 'Saturday') {
									if ($office_shift[0]['saturday_in_time'] == '') {
										$in_time = '00:00:00';
										$out_time = '00:00:00';
									} else {
										$in_time = $office_shift[0]['saturday_in_time'];
										$out_time = $office_shift[0]['saturday_out_time'];
									}
								} else if ($day == 'Sunday') {
									if ($office_shift[0]['sunday_in_time'] == '') {
										$in_time = '00:00:00';
										$out_time = '00:00:00';
										// $holiday_name = 'Sunday';
									} else {
										$in_time = $office_shift[0]['sunday_in_time'];
										$out_time = $office_shift[0]['sunday_out_time'];
									}
								}
								$check_attendance = staff_attendance_monthly_value($attendance_date, $staffID, $branchID);
								//echo 'attendance_date=========='.$attendance_date.'============='.$check_attendance."<br>";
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
								//echo $check_attendance;
								if ($check_attendance > 0) {

									$attendance_data = staff_attendance_monthly_in_outData($attendance_date, $staffID, $branchID);
									/*------------------------TIME CALCULATION---------------------------------*/
									$checkintime = $attendance_data[0]['intime'];
									// echo $checkintime;
									$checkouttime = $attendance_data[0]['outtime'];
									if ($checkintime == '') {
										$checkintime = "00:00:00";
									}
									else{
										$checkinDateTime = new DateTime($checkintime);
											$check_in = get_timeHour($checkintime);
									}
									if ($checkintime == '') {
										$checkouttime = "00:00:00";
									}
									else{
                                     $checkoutDateTime = new DateTime($checkouttime);
									  $check_out = get_timeHour($checkouttime);
									}
									//$checkinDateTime = new DateTime($checkintime);
									
									$timeDifference = $checkinDateTime->diff($checkoutDateTime);
									$totalHours = $timeDifference->h + ($timeDifference->i / 60);
									$totalMinute = $totalHours * 60;

								
								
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
									$leave_date_chck = $this->Staff_model->leave_date_check($branchID, $staffID, $attendance_date);
									$holiday_date_check = $this->Staff_model->holiday_date_check($branchID, $attendance_date, $sessionID);
									$absent_date_check = $this->Staff_model->getstaffAbsentDate($branchID, $staffID, $attendance_date);
									if ($holiday_date_check) {
										$event_name = $holiday_date_check[0]['holiday_title'];
										$status = 'Holiday';
										$holiday_name = $event_name;
									} else if ($leave_date_chck) { // on leave
										$ltype = $this->Staff_model->leave_typedata($leave_date_chck[0]['leave_type_id']);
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
									} else {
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
						//exit;
						$data['report'] = $reportData;
						$data['setting_lateabsent_day'] = $generalsetting[0]['late_absent_day'];

						$data['total_timewaste'] = secondtohours($total_monthlyTimewaste);
						$data['total_overtime'] = secondtohours($total_overTime);
						$data['no_of_absent'] = $total_absents;
						$data['total_half_day'] = $total_half_days;
						$data['total_late_day'] = $total_late;
						//salary calculation//
						$user_details =  $this->Staff_model->getstaffdetails3($staffID, $branchID);
						$basic_salary = @$user_details[0]['net_amount'];
						$per_day_price = @$user_details[0]['net_amount'] / 30;
						$half_day_price = (@$user_details[0]['net_amount'] / 30) / 2;
						$hourly_rate = @$user_details[0]['net_amount'] / 30 / 8;
						$data['basic_salary'] = $basic_salary;
						$data['per_day_salary'] = round($per_day_price);
						$data['halfday_salary'] = round($half_day_price);
						$data['hourly_salary'] = round($hourly_rate);
						//echo $generalsetting[0]['late_absent_day'];exit;
						if (
							!empty($generalsetting[0]['late_absent_day'])
							&& $generalsetting[0]['late_absent_day'] != NULL
							&& $generalsetting[0]['late_absent_day'] != 0
						) {
							$data['Total_Late_Absent'] = $total_late_absent = intdiv($total_late, $generalsetting[0]['late_absent_day']);
						} else {
							$total_late_absent = 0;
						}
						$data['Total_Fullday_Working'] = $total_fulldays = 30 - ($total_absents  +  $total_half_days + $total_late_absent);
						$data['Total_Fullday_Salary'] = $total_full_salary = round($total_fulldays * $per_day_price);
						$data['Total_halfday_Salary'] = $total_half_salary = round($total_half_days * $half_day_price);

						$overtime_hours = round($total_overTime / 60);
						$data['Total_overtime_Salary'] = $total_overtime_salary = round($hourly_rate * $overtime_hours);
						$data['Total_Payable_Amount'] = round($total_full_salary + $total_half_salary + $total_overtime_salary);
						$arr = array('Status' => "Success", 'data' => $data);
					} else {
						$arr = array('Status' => "Failed", "msg" => "no data found");
						echo json_encode($arr);
						exit;
					}
				}

				//$data['assttendenceData'] = $this->Attendace_model->getstaffDetailsbyID($staffID);


			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
		echo json_encode($arr);
	}

	public function studentlistforAttendence()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$staffID = $jwtData['ID'];
				$branchID = $jwtData['branchID'];
				$active_session = $jwtData['active_session'];
				$section_id = $this->input->get('section_id');
				$class_id = $this->input->get('class_id');
				$date = $this->input->get('date');
				// /echo $date;exit;
				if ($date == NULL && $date == "") {
					$date = date('Y-m-d');
				}
				$session = $this->input->get('session_id');
				//echo $session;exit;
				$data = array();
				if ($data['student'] = $this->Attendace_model->searchAttendenceClassSection($branchID, $date, $section_id, $class_id,$active_session)) {
					$data['sunday'] = $this->Attendace_model->sunday($date);
					$data['week_off'] = isweekDayOff($branchID, $date); //$this->Attendace_model->sunday($date);
					$data['holiday'] = $this->Attendace_model->holiday($date, $session, $branchID);
					$data['total'] = $this->Attendace_model->studentpresentabsentdata($date, $branchID, $section_id, $class_id);
					http_response_code('200');
					$arr = array(
						'Status' => "Success",
						'data' => $data,
					);
				} else {
					$arr = array(
						'Status' => "Failed",
						'data' => [],
						'msg' => "No data found."
					);
				}
			} catch (Exception $e) {
				http_response_code(401);
				echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.' . $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function studentsearchbyClassSection()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$page = $this->input->get('page');
			$perPage = $this->input->get('per_page');
			$classID = $this->input->get('cID');
			$sectionID = $this->input->get('sID');
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$active_session = $jwtData['active_session'];
				$totalRows = $this->Student_model->getstudentTotalRows($branchID, $classID, $sectionID, null, $active_session);
				$totalPages = ceil($totalRows / $perPage);
				if ($totalRows == 0) {
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				} else {
					if ($page <= 0 || $page > $totalPages) {
						$arr = array(
							'Status' => "Failed",
							'data' => [],
							'msg' => "Invalid page number."
						);
					} else {
						$offset = ($page - 1) * $perPage;
						$header = $this->input->request_headers();
						if ($data = $this->Student_model->fetchstudenttableforList($branchID, $offset, $perPage, $classID, $sectionID, $key = NULL, $active_session)) {
							http_response_code('200');
							$arr = array(
								'Status' => "Success",
								'data' => $data,
								'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
							);
						} else {
							$arr = array(
								'Status' => "Failed",
								'data' => [],
								'msg' => "No data found."
							);
						}
					}
				}
			} catch (Exception $e) {
				http_response_code(401);
				echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function studentstatusupdate()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {

				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$staffID = $jwtData['ID'];
				$branchID = $jwtData['branchID'];
				$params   = json_decode(file_get_contents('php://input'), true);
				$attendanceData=$params['attendanceData'];
				$attendancedate=$params['attendanceDate'];
				$class_id=$params['class_id'];
				$section_id=$params['section_id'];
				
				if($this->Attendace_model->studentAttendanceByTeacher($attendancedate,$attendanceData,$staffID,$branchID,$class_id,$section_id)){
					$arr = array('Status' => "Success","msg" => "Student attendence added");
				}else{
					$arr = array('Status' => "Failed", "msg" => "!ohh someting went wrong Please Try Again..");
				}
				http_response_code('200');
				echo json_encode($arr);
				//$this->sendpushnotification($attendanceData,$attendancedate,$branchID);
				
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}
	public function studentAttendanceNotification()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$branchID = $jwtData['branchID'];
				$params   = json_decode(file_get_contents('php://input'), true);
				$attendanceData=$params['attendanceData'];
				$date=$params['attendanceDate'];
				$title = "Attendence Notification";
				$path = "notifiction";
				$attendance_date=$date.' '. date('H:i:s');
		        foreach ($attendanceData as $val) {
					$student_session = $this->Attendace_model->studentsessiondetails($val['student_session_id'], $branchID);
					$student_name = $val['full_name'];
					$guardian_phone =$student_session[0]['guardian_phone'];
						if ($val['attendence_type_id'] == '1') {
							$message_body = "Dear Parent Your child $student_name is Present at '" .$attendance_date . "'";
						} elseif ($val['attendence_type_id'] == '4') {
							$message_body = "Dear Parent today, Your child $student_name is Absent  at '" . $attendance_date  . "'";
						}
						$token = $student_session[0]['device_token'];
						if ($token != NULL || !empty($token)) {
							 pushnotificationCommunication($title, $message_body, $token, $path, $branchID);
						}
						// sendWhatsapp($branchID,$message_body,$guardian_phone);
	            }
				$arr = array('Status' => "Success","msg" => "Notification sent successfully");
				echo json_encode($arr);
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}
	public function removeAssignStudentSubject()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			try {
				$header = $this->input->request_headers();
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				  $active_session= $jwtData['active_session'];
			      $student_id = $this->input->get('id');
				  $subject_ids = $this->Academy_model->removeAssignStudentSubject($branchID, $student_id,$active_session);
			      if($arr= $this->Academy_model->getstudentClasssubjectByStudentIdGetAssignedSubject($branchID, $student_id,$subject_ids))
				  {
					http_response_code('200');
				  }	else{
					  $arr = array();
				  }	
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function getstudentClasssubjectByStudentId()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			try {
				$header = $this->input->request_headers();
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				  $student_id = $this->input->get('id');
				  $studentBasicDetails=$this->Student_model->studentBasicDetails($student_id,$branchID);
				if ($subject_data = $this->Academy_model->getstudentClasssubjectByStudentId($branchID, $student_id)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $subject_data,"studentBasicDetails" => $studentBasicDetails);
				} else {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => [],"studentBasicDetails" => $studentBasicDetails);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function unAssigneStudentSubject()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			try {
				$header = $this->input->request_headers();
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$active_session= $jwtData['active_session'];
				$params   = json_decode(file_get_contents('php://input'), true);
				$student_id = $params['student_id'];
				$subject_arr = $params['subject'];
				$subject_ids = array_column($subject_arr, 'value');
				if($arr= $this->Academy_model->getstudentClasssubjectByStudentIdGetAssignedSubject($branchID, $student_id,$subject_ids))
				  {
						if($this->Academy_model->updateUnassignedSubject($arr,$student_id,$active_session))
						{
							$arr = array('Status' => "Success");
						}
				  }else{
						if($this->Academy_model->removeUnassignedSubject($student_id,$active_session))
						{
								$arr = array('Status' => "Success");
						}
				  }
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	
	
}
