<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';
class Mark extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->objOfJwt = new CreatorJwt();
		$this->load->model('Exam_model');
		$this->load->model('Common_model');
		$this->load->model('Attendace_model');
		$this->load->model('Academy_model');
		//header('Access-Control-Allow-Origin: *');
		//header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
		//header('Access-Control-Max-Age: 1000');
		//header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
	}

	public function getstudentMarklist()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$page = $this->input->get('page');
			$perPage = $this->input->get('per_page');
			$class_id = $this->input->get('class_id');
			$section_id = $this->input->get('section_id');
			$exam = $this->input->get('exam_id');
			$header = $this->input->request_headers();
			try {
				$data = array();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$totalRows = $this->Attendace_model->getTotalRowsofstudent($branchID, $section_id, $class_id);
				if ($ID = $this->Exam_model->getstudent($section_id, $class_id, $branchID)) {
					$studentID = array();
					foreach ($ID as $key => $val) {
						array_push($studentID, $val['id']);
					}
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "No student present");
				}
				$totalmarks = $this->Exam_model->gettotalmarkNew($exam, $section_id, $branchID);
				$class = $this->Exam_model->getclass($class_id);
				$section = $this->Exam_model->getsection($section_id);
				// echo $totalmarks;exit;
				// print_r($studentID);exit;
				if ($totalRows > $perPage) {
					$totalPages = ceil($totalRows / $perPage);
				} else {
					$totalPages = 1;
				}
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
						if ($data = $this->Exam_model->searchstudentmarks($branchID, $offset, $perPage, $exam, $studentID, $totalmarks)) {
							$data = array_map(function ($student) use ($totalmarks, $class, $section) {
								if (is_numeric($student['total_marks']) && is_numeric($totalmarks) && $totalmarks != 0) {
									$percentage = ($student['total_marks'] / $totalmarks) * 100;
									$student['percentage'] = number_format($percentage, 2);
								} else {
									$student['percentage'] = "N/A";
								}
								$student['fullmarks'] = $totalmarks;
								$student['class'] = $class;
								$student['section'] = $section;
								return $student;
							}, $data);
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

	public function getstudentMarklistNew()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$page = $this->input->get('page');
			$perPage = $this->input->get('per_page');
			$class_id = $this->input->get('class_id');
			$section_id = $this->input->get('section_id');
			$exam = $this->input->get('exam_id');
			$header = $this->input->request_headers();
			try {
				$data = array();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$active_session = $jwtData['active_session'];
				$totalRows = $this->Attendace_model->getTotalRowsofstudent($branchID, $section_id, $class_id);
				if ($studentID = $this->Exam_model->getstudent($section_id, $class_id, $branchID)) {
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "No student present");
				}
				$totalmarks = $this->Exam_model->gettotalmarkFinal($exam, $section_id, $branchID);
				$class = $this->Exam_model->getclass($class_id);
				$section = $this->Exam_model->getsection($section_id);
				if ($totalRows > $perPage) {
					$totalPages = ceil($totalRows / $perPage);
				} else {
					$totalPages = 1;
				}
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
						if ($data = $this->Exam_model->searchstudentmarksNepal($branchID, $offset, $perPage, $exam, $studentID, $totalmarks)) {

							$data = array_map(function ($student) use ($totalmarks, $class, $section, $exam, $studentID) {

								if (is_numeric($student['total_marks']) && is_numeric($totalmarks) && $totalmarks != 0) {
									$percentage = ($student['total_marks'] / $totalmarks) * 100;
									$student['percentage'] = number_format($percentage, 2);
									$student['report'] = 'Report Generated';
								} else {
									$student['percentage'] = "---";
									$student['report'] = 'Report Not Generated';
								}
								//	print_r($student['id']);
								if ($remarksData =  $this->Common_model->getdatabyID('student_exam_remarks', array("fk_student_id" => $student['id'], "fk_exam_id" => $exam))) {
									$student['remarks'] = $remarksData[0]['exam_remarks'];
									$student['others'] = $remarksData;
								} else {
									$student['remarks'] = "";
									$student['others'] = [];
								}

								//print_r($remarksData);exit;
								$student['fullmarks'] = $totalmarks;
								$student['class'] = $class;
								$student['section'] = $section;

								$student['marksStatus'] = $this->Exam_model->getMarksStatusByExamStudent($exam, $student['id']);
								return $student;
							}, $data);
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
	public function getstudentMarklistBulk()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {

			$class_id = $this->input->get('class_id');
			$section_id = $this->input->get('section_id');
			$exam = $this->input->get('exam_id');
			$header = $this->input->request_headers();
			try {
				$data = array();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				if ($studentID = $this->Exam_model->getstudent($section_id, $class_id, $branchID)) {
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "No student present");
				}
				$totalmarks = $this->Exam_model->gettotalmarkFinal($exam, $section_id, $branchID);
				$class = $this->Exam_model->getclass($class_id);
				$section = $this->Exam_model->getsection($section_id);
				if ($data = $this->Exam_model->getstudentMarklistBulk($branchID, $exam, $studentID, $totalmarks)) {

					$data = array_map(function ($student) use ($totalmarks, $class, $section, $exam, $studentID) {

						if (is_numeric($student['total_marks']) && is_numeric($totalmarks) && $totalmarks != 0) {
							$percentage = ($student['total_marks'] / $totalmarks) * 100;
							$student['percentage'] = number_format($percentage, 2);
							$student['report'] = 'Report Generated';
						} else {
							$student['percentage'] = "---";
							$student['report'] = 'Report Not Generated';
						}

						if ($remarksData =  $this->Common_model->getdatabyID('student_exam_remarks', array("fk_student_id" => $student['id'], "fk_exam_id" => $exam))) {
							$student['remarks'] = $remarksData[0]['exam_remarks'];
							$student['others'] = $remarksData;
						} else {
							$student['remarks'] = "";
							$student['others'] = [];
						}

						//print_r($remarksData);exit;
						$student['fullmarks'] = $totalmarks;
						$student['class'] = $class;
						$student['section'] = $section;

						$student['marksStatus'] = $this->Exam_model->getMarksStatusByExamStudent($exam, $student['id']);
						return $student;
					}, $data);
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
				echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function getmarksDetailsbyID()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$studentID = $this->input->get('student_id');
			$exam = $this->input->get('exam_id');
			$header = $this->input->request_headers();
			try {
				$data = array();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				//echo $studentID;exit;
				if ($data['marks_details'] = $this->Exam_model->getStudentMarksdetails($branchID, $exam, $studentID)) {
					// print_r($data['marks_details']);
					// exit;
					$attendanceData = [];

					foreach ($data['marks_details'] as $key => $value) {
						$date = $value['date_of_exam'];
						$student_session_id = $value['student_session_id'];

						$attendance = "No";
						$attendanceResult = $this->Exam_model->checkpresent($student_session_id, $date);
						if ($attendanceResult !== false) {
							foreach ($attendanceResult as $result) {
								if ($result['attendence_type_id'] == 1) {
									$attendance = "Yes";
									break;
								}
							}
						}
						$attendanceData[] = [
							'date' => $date,
							'attendance' => $attendance
						];
					}

					if ($grade = $this->Exam_model->getgrade($branchID)) {
						$grade = $grade;
					} else {
						$grade = NULL;
					}


					$data['student_info'] = $this->Attendace_model->studentData($studentID);
					$data['Brand_info'] = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
					//print_r($data);exit;
					http_response_code('200');
					$arr = array(
						'Status' => "Success",
						'data' => $data
					);
				} else {
					http_response_code('400');
					$arr = array(
						'Status' => "Failed",
						'data' => [],
						'msg' => "No data found."
					);
				}
			} catch (Exception $e) {
				http_response_code(401);
				echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
				exit;
			}
			echo json_encode($arr);
		}
	}


	public function getSubjectsaccordingtoExam()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			try {
				$header = $this->input->request_headers();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$examID = $this->input->get('exam_id');
				$classID = $this->input->get('class_id');
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				if ($subject_data = $this->Exam_model->getSubjectsAccordingtoExamidNEW($branchID, $examID, $classID)) {
					$mergedData = [];
					$mergedData[] = array(
						'label' => $subject_data['key'],
						'options' => $subject_data['data'],
					);
					$jsonOutput = json_encode($mergedData, JSON_PRETTY_PRINT);
					http_response_code('200');
					echo $jsonOutput;
					exit;
				} else {
					$arr = [];
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function getExamSubject()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			try {
				$header = $this->input->request_headers();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$examID = $this->input->get('exam_id');
				$classID = $this->input->get('class_id');
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				if ($arr = $this->Exam_model->getExamSubject($branchID, $examID, $classID)) {
					http_response_code('200');
				} else {
					$arr = [];
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function getmarkssheetDetails()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$studentID = $this->input->get('student_id');
			$exam = $this->input->get('exam_id');
			$session_id = $this->input->get('session_id');
			$header = $this->input->request_headers();
			try {
				$data = array();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				// print_r($jwtData);exit;
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$overall_grade = [];
				$total_marks = 0;
				$out_of = 0;
				$total_marks_percent = 0;

				if ($student_data = $this->Exam_model->getstudentdatabyIDs($branchID, $studentID)) {

					if ($examDetails = $this->Exam_model->getExamDetails($branchID, $exam)) {
						$assessment_type = $examDetails[0]['assessment_type'];
						$assessment_id = $examDetails[0]['assessment_id'];

						//echo $assessment_type; exit;
						if ($schedule = $this->Exam_model->getexamSceduleDetailsdetails($branchID, $exam, $studentID, $student_data[0]['class_id'], $student_data[0]['section_id'])) {
							if ($grade = $this->Exam_model->getgrade($branchID)) {
								$grade = $grade;
							} else {
								$grade = NULL;
							}
							// print_r($schedule);exit;
							foreach ($schedule as $key => $examSchedule) {
								if ($attendance_data = $this->Attendace_model->student_attendances_check($examSchedule['date_of_exam'], $student_data[0]['student_session_id'], $branchID)) {
									$schedule[$key]['attendance'] = $attendance_data[0]['type'];
								} else {
									$schedule[$key]['attendance'] = 'Absent';
								}
								// if (!isset($schedule[$key]['total_marks'])) {
								// 	$schedule[$key]['total_marks'] = 0;
								// }
								$schedule[$key]['main_subject_marks'] = 0;
								$schedule[$key]['grade'] = '';
								//$filtered_assessment_marks = [];
								$filtered_assessment_marks = $this->Exam_model->assement_heading($assessment_id);
								$student_marks = $this->Exam_model->getexamStudentMarks($branchID, $exam, $examSchedule['classes_id'], $examSchedule['subjects_id'], $examSchedule['fk_section_id'], $studentID);
								if (count($student_marks) > 0) {

									if ($assessment_type == 'Exam_wise') {
										if ($practical_marks = $this->Exam_model->getExamAssesmentmarks($student_marks[0]['id'])) {

											// foreach ($practical_marks as $assessment) {
											// 	$filtered_assessment_marks[] = [
											// 		'id' => $assessment['id'],
											// 		'title' => $assessment['title'],
											// 		'max_marks' => $assessment['max_marks']
											// 	];
											// }
											$schedule[$key]['assement_marks'] = $practical_marks;
											$total_assessment_marks = 0;
											$total_assessment_fullmarks = 0;
											foreach ($practical_marks as $assessment) {
												$total_assessment_marks += $assessment['marks'];
												$total_assessment_fullmarks += $assessment['max_marks'];
											}
											$total_assessment_mark = number_format($total_assessment_marks, 2);
											$schedule[$key]['total_assessment_marks'] = $total_assessment_mark;
											$schedule[$key]['total_assessment_fullmarks'] = $total_assessment_fullmarks;
										}
									} else if ($assessment_type == 'subject_wise' || $assessment_type == 'only_assessment') {
										$subjectwise_aseesment = $this->Exam_model->getExamSubjectskillsmarks($student_marks[0]['id']);
										//print_r($subjectwise_aseesment);exit;

									} else {
									}

									// echo $student_marks[0]['exam_marks'];
									$schedule[$key]['main_subject_marks'] = $student_marks[0]['exam_marks'];
									$marks_percent = ($student_marks[0]['exam_marks'] / $schedule[$key]['full_marks']) * 100;
									if (!empty($grade)) {
										foreach ($grade as $keys => $values) {
											if ($values['mark_from'] <= round($marks_percent) && $values['mark_to'] >= round($marks_percent)) {
												$schedule[$key]['grade'] = $values['grade_title'];
											}
										}
									}
								} else {
								}
								$total_marks += $schedule[$key]['main_subject_marks'];
								$out_of +=  $schedule[$key]['full_marks'];
							}
							$total_marks_percent = ($total_marks / $out_of) * 100;
							if (!empty($grade)) {
								foreach ($grade as $keys => $values) {
									if ($values['mark_from'] <= $total_marks_percent && $values['mark_to'] >= $total_marks_percent) {
										$overall_grade = $values['grade_title'];
									}
								}
							}

							$exam_settings = $this->Common_model->fetch_all_table_new('exam_settings', array('fk_branchID' => $branchID, 'exam_name_id' => $exam));
							$exam_data = $this->Common_model->fetch_all_table_new('exam_name', array('fk_branchID' => $branchID, 'id' => $exam));
							$exam_type_data = $this->Common_model->fetch_all_table_new('exam_type', array('fk_branchID' => $branchID, 'id' => $exam_data[0]['exam_type_id']));
							$academic_year = $this->Common_model->fetch_all_table_new('academy_years', array('fk_branchID' => $branchID, 'status' => 'Active'));
							$start_date = $academic_year[0]['start_date'];
							$end_date = $academic_year[0]['end_date'];
							$settings = $this->Common_model->fetch_all_table_new('settings', array('fk_branchId' => $branchID));
							$weeklyOff = json_decode($settings[0]['weekly_off']);
							$holidays = $this->Attendace_model->getHolidays($branchID, $start_date, $end_date);
							$total_working = $this->Attendace_model->getTotalWorkingDays($start_date, $end_date, $weeklyOff, $holidays);
							$total_attendance = $this->Attendace_model->getTotalStudentAttendanceInAY($start_date, $end_date, $studentID, $branchID);
						} else {
							http_response_code('200');
							$arr = array(
								'Status' => "Failed",
								'data' => [],
								'msg' => "Something went wrong please try again"
							);
						}

						$Brand_info = $this->Exam_model->getbranchData($branchID, $session_id);
						$arr = array(
							'Status' => "Success",
							'data' => $schedule,
							'examDetails' => $examDetails,
							'assesment_heading' => $filtered_assessment_marks,
							'marks_details' => array("total_marks" => $total_marks, "out_of" => $out_of, 'overall_grade' => $overall_grade),
							'grade' => $grade,
							'student_Date' => $student_data,
							'branch_data' => $Brand_info,
							'total_working' => $total_working,
							'student_attendance' => $total_attendance,
							'exam_settings' => $exam_settings,
							'exam_type_data' => $exam_type_data,
							'msg' => "Here are all data"
						);
						// print_r($arr);exit;
					} else {
						http_response_code('200');
						$arr = array(
							'Status' => "Failed",
							'data' => [],
							'msg' => "No exam found or Exam not finished yet"
						);
					}
				} else {
					http_response_code('400');
					$arr = array(
						'Status' => "Failed",
						'data' => [],
						'msg' => "No data found."
					);
				}
			} catch (Exception $e) {
				http_response_code(401);
				echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function getmarkssheetDetailsNew()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$studentID = $this->input->get('student_id');
			$exam_id = $this->input->get('exam_id');
			$session_id = $this->input->get('session_id');
			$header = $this->input->request_headers();
			try {
				$data = array();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				// print_r($jwtData);exit;
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				// echo $exam_id; exit;
				$data = $this->getstudentExammarks($branchID, $studentID, $exam_id, $session_id);
				//print_r($data);exit;

				$exam_type_id = @$data['exam_details'][0]['exam_type_id'];

				/*-------------------NOTE--------------------------------
				$exam_type_id=1 i.e Half Yearly Exam
				$exam_type_id=2 i.e Annual Exam
				-------------------NOTE------------------------- */

				$previousExam = array();
				if ($exam_type_id == 2) {
					//	echo 22222; exit;
					if ($getpreviousExam = $this->Exam_model->getpreviousExamid($exam_id, $session_id, $branchID, $studentID)) {
						$previousExam = $this->getstudentExammarks($branchID, $studentID, $getpreviousExam[0]['exam_id'], $session_id);
					}
				} else {
				}
				//echo "<pre>";
				///print_r($data);exit;
				/*----------------GET Previous Exam Detials --------------------*/
			} catch (Exception $e) {
				http_response_code(401);
				echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
				exit;
			}
			// print_r($arr);exit;
			//echo json_encode($data);
			echo json_encode(array('Status' => "Success", 'data' => $data, 'previousExam' => $previousExam, 'exam_type' => $exam_type_id));
			exit;
		}
	}
	public function getmarkssheetDetailsV2()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$studentID = $this->input->get('student_id');
			$exam_id = $this->input->get('exam_id');
			$session_id = $this->input->get('session_id');
			$header = $this->input->request_headers();
			try {
				$data = array();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				// print_r($jwtData);exit;
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				// echo $exam_id; exit;


				$examGroup = $this->Exam_model->getExamGroup($exam_id);
				//print_r($examGroup);exit;


				foreach ($examGroup as $key => $exam) {
					$exam_id = $exam['child_exam_id'];
					$dataexam = $this->getstudentExammarks($branchID, $studentID, $exam_id, $session_id);
					$data[$key]['data'] =  $dataexam;
					$data[$key]['exam_type'] = $dataexam['exam_details'][0]['exam_type_id'];
				}



				// $exam_type_id = $data['exam_details'][0]['exam_type_id'];

				// /*-------------------NOTE--------------------------------
				// $exam_type_id=1 i.e Half Yearly Exam
				// $exam_type_id=2 i.e Annual Exam
				// -------------------NOTE------------------------- */

				// $previousExam = array();
				// if ($exam_type_id == 2) {
				// 	//	echo 22222; exit;
				// 	if ($getpreviousExam = $this->Exam_model->getpreviousExamid($exam_id, $session_id, $branchID, $studentID)) {
				// 		$previousExam = $this->getstudentExammarks($branchID, $studentID, $getpreviousExam[0]['exam_id'], $session_id);
				// 	}
				// } else {
				// }
				//echo "<pre>";
				///print_r($data);exit;
				/*----------------GET Previous Exam Detials --------------------*/
			} catch (Exception $e) {
				http_response_code(401);
				echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
				exit;
			}
			// print_r($arr);exit;

			echo json_encode(array('Status' => "Success", 'data' => $data));
			exit;
		}
	}
	// ************ For Testing***************

	private function getstudentExammarks($branchID, $studentID, $exam, $session_id)
	{
		//echo 1111; exit;
		//echo "branchID====$branchID=====studentID====$studentID=== exam =====$exam ====$session_id "; exit;
		$total_marks = 0;
		$out_of = 0;
		$all_total_assesment_marks = 0;
		$all_total_assesment_obtained_marks = 0;
		$overall_grade = 0;
		$filtered_assessment_marks = [];
		$subjectAssessmentdata = [];
		$total_main_exam_marks = 0;
		$total_minior_exam_marks = 0;
		$total_marks_percent = 0;
		$grade = NULL;
		$total_working = 0;
		$total_attendance = 0;
		$exam_settings = [];
		$exam_type_data = [];
		$exam_data = [];
		$remarks = '';
		$others = [];
		$coscholasticgrade = $this->Common_model->fetch_all_table_new('gradecoscholastic', array('fk_branchID' => $branchID));
		
		if ($studentmain = $this->Exam_model->getmainadinationmarks($branchID, $exam, $studentID, 'Main')) {
			$total_assesment = 0;
			$main_totaltheory_marks = 0;
			foreach ($studentmain as $key => $exam_marks_id) {
				$main_totaltheory_marks += $exam_marks_id['totaltheory'];
				$exam_type_marks_id = $exam_marks_id['exam_type_marks_id'];
				if ($assementMarks =  $this->Exam_model->assementMarks($exam_type_marks_id)) {
					$total_assesment += $assementMarks[0]['assessment_total'];
				}
			}
			$total_main_exam_marks = $main_totaltheory_marks + $total_assesment;
		}
		if ($student_minor = $this->Exam_model->getmainadinationmarks($branchID, $exam, $studentID, 'Additional')) {

			$total__minior_assesment = 0;
			$minior_totaltheory_marks = 0;
			foreach ($student_minor as $key => $exam_minory_marks_id) {
				$minior_totaltheory_marks += $exam_minory_marks_id['totaltheory'];
				$exam_type_marks_id = $exam_minory_marks_id['exam_type_marks_id'];
				if ($assementMarksMinior =  $this->Exam_model->assementMarks($exam_type_marks_id)) {
					$total__minior_assesment += $assementMarksMinior[0]['assessment_total'];
				}
			}
			$total_minior_exam_marks = $minior_totaltheory_marks + $total__minior_assesment;
		}
		$notAssignedSubjectids = $this->Academy_model->removeAssignStudentSubject($branchID, $studentID, $session_id);
		if ($student_data = $this->Exam_model->getstudentdatabyExams($branchID, $studentID)) {
			$coscholastic_category = $this->Academy_model->getscholasticCategoryByClassIdExam($branchID, $student_data[0]['class_id']);
			foreach ($coscholastic_category as $co_cat_key => $coscholastic_cat) {
				$coscholastic = $this->Exam_model->getcoscholasticListByCategoryIdResult($coscholastic_cat['id'], $branchID, $studentID);
				$coscholastic_category[$co_cat_key]['data'] = $this->Exam_model->getCoscholasticMarksResult($branchID, $studentID, $exam, $coscholastic_cat['id']);
			}
			if ($examDetails = $this->Exam_model->getExamDetails($branchID, $exam)) {
				$assessment_type = $examDetails[0]['assessment_type'];
				$assessment_id = $examDetails[0]['assessment_id'];
				if ($schedule = $this->Exam_model->getexamSceduleDetailsdetailsNew($branchID, $exam, $studentID, $student_data[0]['class_id'], $student_data[0]['section_id'], $notAssignedSubjectids)) {

					if ($grade = $this->Exam_model->getgrade($branchID)) {
						$grade = $grade;
					} else {
						$grade = [];
					}
					// echo "<pre>";
					//  print_r($schedule);exit;
					foreach ($schedule as $key => &$item) {
						if (!empty($schedule[$key + 1])) {
							if ($schedule[$key]['subjects_id'] == $schedule[$key + 1]['subjects_id']) {

								if ((empty($schedule[$key]['practical_full_marks']) || $schedule[$key]['practical_full_marks'] == 0) && (empty($schedule[$key]['practical_pass_marks']) || $schedule[$key]['practical_pass_marks'] == 0)) {
									$schedule[$key]['full_marks'] = $schedule[$key + 1]['full_marks'];
									$schedule[$key]['passing_marks'] = $schedule[$key + 1]['passing_marks'];
									$schedule[$key]['practical_full_marks'] = $schedule[$key + 1]['practical_full_marks'];
									$schedule[$key]['practical_pass_marks'] = $schedule[$key + 1]['practical_pass_marks'];
									$schedule[$key]['practical_start_to'] = $schedule[$key + 1]['start_to'];
									$schedule[$key]['practical_end_from'] = $schedule[$key + 1]['end_from'];
									$schedule[$key]['practical_date_of_exam'] = $schedule[$key + 1]['date_of_exam'];
									$schedule[$key]['practical_room_no'] = $schedule[$key + 1]['room_no'];
									unset($schedule[$key + 1]);
								}
							}
						}
					}
					//echo "<pre>";
					//	print_r($schedule);exit;


					foreach ($schedule as $key => $examSchedule) {

						if ($attendance_data = $this->Attendace_model->student_attendances_check($examSchedule['date_of_exam'], $student_data[0]['student_session_id'], $branchID)) {
							$schedule[$key]['attendance'] = $attendance_data[0]['type'];
						} else {
							$schedule[$key]['attendance'] = 'Absent';
						}
						$schedule[$key]['theory_subject_marks'] = 0;
						$schedule[$key]['practical_subject_marks'] = 0;
						$schedule[$key]['grade'] = '';
						$student_marks = $this->Exam_model->getexamStudentMarks($branchID, $exam, $examSchedule['classes_id'], $examSchedule['subjects_id'], $examSchedule['fk_section_id'], $studentID);

						//print_r($student_marks);
						//fk_assement_type_id
						if (count($student_marks) > 0) {
							//print_r($student_marks);exit;

							// if($assessment_type=='Exam_wise')
							// {

							if ($practical_marks = $this->Exam_model->getExamAssesmentmarks($student_marks[0]['id'], $student_marks[0]['fk_assement_type_id'])) {
								// echo "<pre>";
								// ($practical_marks);exit;



								$schedule[$key]['assement_marks'] = $practical_marks;
								$total_assessment_marks = 0;
								$total_assessment_fullmarks = 0;
								foreach ($practical_marks as $assessment) {

									$total_assessment_marks += $assessment['marks'];
									$total_assessment_fullmarks += $assessment['max_marks'];
								}
								//echo count($practical_marks);
								//print_r($practical_marks);
								$total_assessment_mark = number_format($total_assessment_marks, 2);

								$schedule[$key]['total_assessment_marks'] = $total_assessment_mark;
								$schedule[$key]['total_assessment_fullmarks'] = $total_assessment_fullmarks;

								if ($examSchedule['subject_type'] == 'Main') {
									$all_total_assesment_marks += $total_assessment_fullmarks;
									$all_total_assesment_obtained_marks += $total_assessment_mark;
								}
							}
							//echo $student_marks[0]['exam_marks']."========".$student_marks[0]['exam_marks']; exit;

							if (($student_marks[0]['exam_marks'] != 0 || !empty($student_marks[0]['exam_marks']))) {
								//echo 55555555; exit;			
								$schedule[$key]['theory_subject_marks'] = $student_marks[0]['exam_marks'];
								//$schedule[$key]['only_theory'] = true;
								//$schedule[$key]['only_practical'] = false;
								if ($examSchedule['subject_type'] === 'Additional') {

									//$schedule[$key]['full_marks'];
									if ($examSchedule['is_theory'] == "yes" &&  $schedule[$key]['full_marks'] != 0 &&  $schedule[$key]['full_marks'] != '') {
										//	echo 'exam_marks=====>'.$student_marks[0]['exam_marks'];
										//echo   'full_marks=====>'.$schedule[$key]['full_marks']; exit;
										$marks_percent = ($student_marks[0]['exam_marks'] / $schedule[$key]['full_marks']) * 100;
									}
									if ($examSchedule['is_practical'] == "yes" &&  $schedule[$key]['practical_full_marks'] !== 0 &&  $schedule[$key]['practical_full_marks'] !== '') {
										$marks_percent = ($student_marks[0]['exam_marks'] / $schedule[$key]['practical_full_marks']) * 100;
									}

									if (!empty($grade)) {
										foreach ($grade as $keys => $values) {
											//echo $marks_percent;exit; 
											if ($values['mark_from'] <= round($marks_percent) && $values['mark_to'] >= round($marks_percent)) {
												//echo $values['grade_title'].'=========>'.$examSchedule['subjects_id'];

												$schedule[$key]['grade'] = $values['grade_title'];
												//echo $marks_percent_theory."<br>"; 
											}
										}
									}
								} else {
									// echo 222222; exit;

									if (!isset($total_assessment_mark) || !isset($total_assessment_fullmarks)) {
										//echo 2;
										if ($student_marks[0]['exam_marks'] != 0 && $schedule[$key]['full_marks'] != 0 && $student_marks[0]['exam_marks'] != '' && $schedule[$key]['full_marks'] != '') {
											$marks_percent = ($student_marks[0]['exam_marks'] / $schedule[$key]['full_marks']) * 100;
										} else {
											$marks_percent = 0;
										}
									} else {
										//echo 3;
										$totalfull_marks_total_assessment_fullmarks = $schedule[$key]['full_marks'] + $total_assessment_fullmarks;
										if ($totalfull_marks_total_assessment_fullmarks != 0 && $total_assessment_fullmarks != '') {
											$marks_percent = (($student_marks[0]['exam_marks'] + $total_assessment_mark) / ($totalfull_marks_total_assessment_fullmarks)) * 100;
										} else {
											$marks_percent = 0;
										}
									}
									if (!empty($grade)) {
										foreach ($grade as $keys => $values) {

											if ($values['mark_from'] <= round($marks_percent) && $values['mark_to'] >= round($marks_percent)) {
												//	echo $values['grade_title'];
												$schedule[$key]['grade'] = $values['grade_title'];

												//echo $marks_percent."__".$values['grade_title']."___".$schedule[$key]['id']."<br>"; 
												//print_r($student_marks[$key]);
											}
										}
										//exit;

									}
								}

								//echo $marks_percent; exit;


							}
							if (($student_marks[0]['practical_marks'] != 0 || !empty($student_marks[0]['practical_marks'])) && (empty($student_marks[0]['exam_marks']) || $student_marks[0]['exam_marks'] == 0)) {

								$schedule[$key]['practical_subject_marks'] = $student_marks[0]['practical_marks'];
								//$schedule[$key]['only_theory'] = false;
								//$schedule[$key]['only_practical'] = true;
								if (!isset($total_assessment_mark) || !isset($total_assessment_fullmarks)) {
									if ($assessment_type != 'only_assessment') {
										//print_r($schedule[$key]['is_practical']); exit;
										// echo $schedule[$key]['practical_full_marks']; exit;
										if ($schedule[$key]['is_practical'] == 'yes' && $schedule[$key]['practical_full_marks'] != 0 && $schedule[$key]['practical_full_marks'] != '') {
											$marks_percent = ($student_marks[0]['practical_marks'] / $schedule[$key]['practical_full_marks']) * 100;
										} else {
											$marks_percent = 0;
										}
									}
								} else {
									$marks_percent = (($student_marks[0]['practical_marks'] + $total_assessment_mark) / ($schedule[$key]['practical_full_marks'] + $total_assessment_fullmarks)) * 100;
								}

								if (!empty($grade)) {


									foreach ($grade as $keys => $values) {
										if ($values['mark_from'] <= round($marks_percent) && $values['mark_to'] >= round($marks_percent)) {
											$schedule[$key]['grade'] = $values['grade_title'];
										}
									}
								}
							} else if (($student_marks[0]['practical_marks'] != 0 || !empty($student_marks[0]['practical_marks'])) && (!empty($student_marks[0]['exam_marks']) || $student_marks[0]['exam_marks'] != 0)) {

								//echo  $student_marks[0]['practical_marks']; exit;
								$schedule[$key]['theory_subject_marks'] = $student_marks[0]['exam_marks'];
								$schedule[$key]['practical_subject_marks'] = $student_marks[0]['practical_marks'];
								//$schedule[$key]['only_theory'] = true;
								//$schedule[$key]['only_practical'] = true;
								$total_obtained_marks = $student_marks[0]['exam_marks'] + $student_marks[0]['practical_marks'];

								//	echo "total_obtained_marks---------------------------".$total_obtained_marks."<br>";
								//echo "full_marks---------------------------".$schedule[$key]['full_marks']."<br>";
								//echo "practical_full_marks---------------------------".$schedule[$key]['practical_full_marks']."<br>";

								if (!isset($total_assessment_mark) || !isset($total_assessment_fullmarks)) {


									$marks_percent_theory = ($total_obtained_marks / ($schedule[$key]['full_marks'] + $schedule[$key]['practical_full_marks'])) * 100;
									//echo "marks_percent_theory============".$marks_percent_theory;

								} else {


									//echo "SUBJECT=========".$total_obtained_marks."<br>";	
									//echo "total_assessment_mark=========".$total_assessment_mark."<br>";	
									//echo "FULL MARKS=========".$schedule[$key]['full_marks'] + $schedule[$key]['practical_full_marks']."<br>";	

									//$total_get_marks= $total_obtained_marks + $total_assessment_mark;
									$total_full_marks = ($schedule[$key]['full_marks'] + $schedule[$key]['practical_full_marks']) + $total_assessment_fullmarks;
									//echo "total_assessment_fullmarks======".$total_assessment_fullmarks;
									//echo "total_full_marks===============".$total_full_marks;
									$marks_percent_theory = (($total_obtained_marks + $total_assessment_mark) / ($total_full_marks)) * 100;
									//echo "total_obtained_marks2222=======".$marks_percent_theory;
								}
								//echo 'vvvvvvvvvvvvvvvvvvvvvvv'.$marks_percent_theory;

								if (!empty($grade)) {
									foreach ($grade as $keys => $values) {
										if ($values['mark_from'] <= round($marks_percent_theory) && $values['mark_to'] >= round($marks_percent_theory)) {
											//echo $values['grade_title'];
											if ($examSchedule['subject_type'] === 'Main') {
												$schedule[$key]['grade'] = $values['grade_title'];
											}
											//echo $marks_percent_theory."<br>"; 
										}
									}
									//exit;
								}
							} else {
							}
							//}else 

							if ($assessment_type == 'subject_wise' || $assessment_type == 'only_assessment') {
								//	echo 11111; exit;
								$subjects_id = $examSchedule['subjects_id'];
								if ($subjectAssessmentMarks = $this->Exam_model->getSubjectAssessment($studentID, $subjects_id, $exam)) {
									$total_assessment_marks = 0;
									//print_r($subjectAssessmentMarks); exit;


									foreach ($subjectAssessmentMarks as $keyAssessment => $assessment) {
										if ($assessment['skill_type'] == 'Regular') {

											$total_assessment_marks += $assessment['marks'];
										}
									}
									foreach ($subjectAssessmentMarks as $assessment_key => $total_assessment_marks_val) {
										if ($total_assessment_marks_val['fk_subject_id'] == $subjects_id) {
											$subjectAssessmentMarks[$assessment_key]['total_assessment_marks'] = $total_assessment_marks;
										}
									}
									//$subjectAssessmentMarks[$key]['total_assessment_marks'] = $total_assessment_marks;

									//$assessment_marks = array_column($subjectAssessmentMarks, 'marks');
									//$total_assessment_marks = array_sum($assessment_marks);


									$schedule[$key]['total_assessment_marks'] = $total_assessment_marks;
									$schedule[$key]['assessment_full_marks'] = $subjectAssessmentMarks[0]['assessment_full_marks'];


									array_push($subjectAssessmentdata, $subjectAssessmentMarks);
								}
								//print_r($subjectAssessmentMarks);exit;

							}
						} else {

							//echo 12233233213123; exit;

							// if($assessment_type=='Exam_wise')
							// {
							$assement_marks = $this->Exam_model->getassement_hedings($exam, $examSchedule['classes_id'], $examSchedule['subjects_id']);
							//print_r($assement_marks);exit;
							$filtered_assessment_marks = $assement_marks;
							$total_assessment_marks = 0;
							$total_assessment_fullmarks = 0;
							foreach ($assement_marks as $keyassment => $assessment) {
								$assement_marks[$keyassment]['marks'] = 0;
								$total_assessment_marks += 0;
								$total_assessment_fullmarks += $assessment['max_marks'];
							}
							$schedule[$key]['assement_marks'] = $assement_marks;
							$total_assessment_mark = number_format($total_assessment_marks, 2);
							$schedule[$key]['total_assessment_marks'] = $total_assessment_mark;


							$schedule[$key]['total_assessment_fullmarks'] = $total_assessment_fullmarks;




							$all_total_assesment_marks += $total_assessment_fullmarks;
							$all_total_assesment_obtained_marks += $total_assessment_mark;
							if ($assessment_type == 'subject_wise' || $assessment_type == 'only_assessment') {
								$subjects_id = $examSchedule['subjects_id'];
								if ($subjectAssessmentMarks = $this->Exam_model->getSubjectAssessment($studentID, $subjects_id, $exam)) {
									array_push($subjectAssessmentdata, $subjectAssessmentMarks);
								}
							}
						}
						if ($examSchedule['subject_type'] == 'Main') {
							$total_marks += $schedule[$key]['theory_subject_marks']; //+$schedule[$key]['practical_subject_marks'];
							$out_of +=  $schedule[$key]['full_marks']; //+ $schedule[$key]['practical_full_marks'];
						}
					}
					//	exit;
					$total_marks . "/" . $out_of;
					if (isset($total_assessment_mark) && !empty($total_assessment_mark) && isset($total_assessment_fullmarks) && !empty($total_assessment_fullmarks)) {
						$total_marks += $all_total_assesment_obtained_marks;

						$out_of += $all_total_assesment_marks;
					}

					$total_marks_percent = ($total_marks / $out_of) * 100;
					if (!empty($grade)) {

						foreach ($grade as $keys => $values) {
							if ($values['mark_from'] <= round($total_marks_percent) && $values['mark_to'] >= round($total_marks_percent)) {
								$overall_grade = $values['grade_title'];
							}
						}
					}
					$exam_settings = $this->Common_model->fetch_all_table_new('exam_settings', array('fk_branchID' => $branchID, 'exam_name_id' => $exam, 'class_id' => $student_data[0]['class_id'], 'section_id' => $student_data[0]['section_id']));
					if ($remarksData =  $this->Common_model->getdatabyID('student_exam_remarks', array("fk_student_id" => $studentID, "fk_exam_id" => $exam))) {
						$remarks = $remarksData[0]['exam_remarks'];
						$others = $remarksData;
					} else {
						$remarks = "";
					}
					//print_r($exam_settings);exit;
					$exam_data = $this->Common_model->fetch_all_table_new('exam_name', array('fk_branchID' => $branchID, 'id' => $exam));

					$exam_type_data = $this->Common_model->fetch_all_table_new('exam_type', array('fk_branchID' => $branchID, 'id' => $exam_data[0]['exam_type_id']));

					$academic_year = $this->Common_model->fetch_all_table_new('academy_years', array('fk_branchID' => $branchID, 'status' => 'Active'));

					$start_date = $academic_year[0]['start_date'];
					$end_date = $academic_year[0]['end_date'];
					$settings = $this->Common_model->fetch_all_table_new('settings', array('fk_branchId' => $branchID));
					$weeklyOff = json_decode($settings[0]['weekly_off']);
					$holidays = $this->Attendace_model->getHolidays($branchID, $start_date, $end_date);
					$total_working = $this->Attendace_model->getTotalWorkingDays($start_date, $end_date, $weeklyOff, $holidays);
					$total_attendance = $this->Attendace_model->getTotalStudentAttendanceInAY($start_date, $end_date, $studentID, $branchID);
				} else {
					http_response_code('200');
					$arr = array(
						'Status' => "Failed",
						'data' => [],
						'msg' => "Something went wrong please try again"
					);
				}
				// print_r($schedule);exit;
				$Brand_info = $this->Exam_model->getbranchData($branchID, $session_id);
				$filtered_assessment_heading = $this->Exam_model->assement_heading($assessment_id);

				$arr = array(
					'Status' => "Success",
					'data' => array_values($schedule),
					'subjectAssessmentMarks' => $subjectAssessmentdata,
					'assesment_heading' => $filtered_assessment_heading,
					'marks_details' => array("total_marks" => $total_marks, "total_main_exam_marks" => $total_main_exam_marks, "total_minior_exam_marks" => $total_minior_exam_marks, "out_of" => $out_of, 'overall_grade' => $overall_grade, 'total_marks_percent' => number_format($total_marks_percent, 2), 'verdict' => 'Pass'),
					'grade' => $grade,
					'coscholastic_grade' => $coscholasticgrade,
					'student_Date' => $student_data,
					'coscholastic' => $coscholastic_category,
					'branch_data' => $Brand_info,
					'total_working' => $total_working,
					'student_attendance' => $total_attendance,
					'exam_settings' => $exam_settings,
					'exam_type_data' => $exam_type_data,
					'exam_details' => $exam_data,
					'remarks' => $remarks,
					'parents_meetings' => $others,
					'msg' => "Here are all data"
				);
				// echo "<pre>";
				// print_r($arr);exit;
			} else {
				http_response_code('200');
				$arr = array(
					'Status' => "Failed",
					'data' => [],
					'msg' => "No exam found or Exam not finished yet"
				);
			}
			return $arr;
		}
	}

	function getmarkssheetDetailsFinal()
	{

		    $studentID = $this->input->get('student_id');
			$exam_id = $this->input->get('exam_id');
			$session_id = $this->input->get('session_id');
			$branchID = 22;

		if ($studentmain = $this->Exam_model->getmainadinationmarks($branchID, $exam_id, $studentID, 'Main')) {
			$total_assesment = 0;
			$main_totaltheory_marks = 0;
			foreach ($studentmain as $key => $exam_marks_id) {
				$main_totaltheory_marks += $exam_marks_id['totaltheory'];
				$exam_type_marks_id = $exam_marks_id['exam_type_marks_id'];
				if ($assementMarks =  $this->Exam_model->assementMarks($exam_type_marks_id)) {
					$total_assesment += $assementMarks[0]['assessment_total'];
				}
			}
			$total_main_exam_marks = $main_totaltheory_marks + $total_assesment;
		}
		if ($student_minor = $this->Exam_model->getmainadinationmarks($branchID, $exam_id, $studentID, 'Additional')) {

			$total__minior_assesment = 0;
			$minior_totaltheory_marks = 0;
			foreach ($student_minor as $key => $exam_minory_marks_id) {
				$minior_totaltheory_marks += $exam_minory_marks_id['totaltheory'];
				$exam_type_marks_id = $exam_minory_marks_id['exam_type_marks_id'];
				if ($assementMarksMinior =  $this->Exam_model->assementMarks($exam_type_marks_id)) {
					$total__minior_assesment += $assementMarksMinior[0]['assessment_total'];
				}
			}
			$total_minior_exam_marks = $minior_totaltheory_marks + $total__minior_assesment;
		}

			



	}  





















































































































































































	
}
