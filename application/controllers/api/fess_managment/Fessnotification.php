<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
require_once APPPATH . '/libraries/CreatorJwt.php';
class Fessnotification extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('FeesCollection_model');
        $this->load->model('Academy_model');
        $this->load->model('Notification_model');
        $this->load->model('Branch_model');
        $this->load->model('Common_model');
        $this->load->helper('main_helper');
        $this->load->helper('fees_helper');
        $this->load->helper('feesnotification_helper');
        $this->load->helper('notification_helper');
    }
    /*----------------------------------------DO NOT TOUCH TESTED OKAY-------------------------------------------------------*/

    public function searchfeesByClassBatchDueDate()
    {
        $feesnotification_helper = new Feesnotification_helper();
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $classes = $this->Academy_model->getClass($branchID);
                $academy_session = $this->Notification_model->getactiveSession($branchID);
                $branchName = $this->Branch_model->getBranchDetails($branchID); 
                $reminder_time = !empty($academy_session[0]['fk_fees_alert']) ? $academy_session[0]['fk_fees_alert'] : 7;
                $date = date('Y-m-d', strtotime("+$reminder_time days"));
                $current_date = date('Y-m-d');

                $academy_session_id = $academy_session[0]['session_id'];
                $batch_id = '';
                if (empty($classes) || !is_array($classes)) {
                    $arr = array('Status' => "Success", 'data' => [], "msg" => "No class found");
                } else {
                    $all_array = array();
                    foreach ($classes as $val) {
                        $class = $val['id'];
                        $section_details = $this->Academy_model->searchsectionoftheClass($class, $branchID);
                        foreach ($section_details as $sections) {
                            $section_id = $sections['value'];
                            $totalRowsData = $this->FeesCollection_model->searchfeesByClassBatchDueDate_rows($branchID, $date, $class, $section_id, $batch_id, $academy_session_id);
                            $getFeesDue = $this->FeesCollection_model->searchfeesByClassBatchDueDate($branchID, $date, $class, $section_id, $batch_id, $academy_session_id);
                            $totalRows = $totalRowsData['num_row'];
                            $get_feesMasterpayment = array();
                            $except_Course_dueStudent_ids = $feesnotification_helper->getStudentExceptCourseDue($totalRowsData['data'], $class, $section_id, $batch_id, $branchID, $date, $academy_session_id);
                            if (is_array($except_Course_dueStudent_ids)) {
                                if (count($except_Course_dueStudent_ids) > 0) {
                                    $get_feesMasterpayment = $this->FeesCollection_model->searchfeesByFeesMasterStudentIds($except_Course_dueStudent_ids, $class, $section_id, $batch_id, $branchID, $academy_session_id);
                                }
                            }
                            $get_feesMasterpaymentAllPaidStudent = $this->FeesCollection_model->searchfeesByFeesMasterStudentIdsPaidStudents($except_Course_dueStudent_ids, $class, $section_id, $batch_id, $branchID, $academy_session_id);
                            $all_due_array = array_merge($getFeesDue, $get_feesMasterpayment, $get_feesMasterpaymentAllPaidStudent);

                            // Merge the arrays into the $all_array
                            $all_array = array_merge($all_array, $all_due_array);
                        }
                    }
                    $due_array = array();
                    foreach ($all_array as $student) {
                        if ($student['payment_status'] === 'due') {
                            $due_array[] = $student;
                        }
                    }
                    if (count($due_array) > 0) {
                        $all_student_data = array();
                        foreach ($due_array as $student) {
                            $student_id = $student['id'];
                            $searchDate = $date;
                            $class = $student['class_id'];
                            $session_details = $this->Common_model->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
                            $session_end = $session_details[0]['end_date'];

                            $upcoming_fees = $feesnotification_helper->getStudentStudentPaidUpcomingFees($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id);
                            // echo "<pre>";print_r($upcoming_fees);
                            $upcoming_feescount = count($upcoming_fees);

                            if ($this->FeesCollection_model->searchStudentTransportfees($branchID, $student_id)) {
                                $trasport_fees = $feesnotification_helper->getTransportFeesDue($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id, $upcoming_feescount);
                                foreach ($trasport_fees as $trasportFees) {
                                    array_push($upcoming_fees, $trasportFees);
                                }
                            }
                            $getStudentinformation = $this->FeesCollection_model->getStudentinformation($branchID, $student_id);
                            usort($upcoming_fees, function ($a, $b) {
                                return new DateTime($a['next_due_date']) <=> new DateTime($b['next_due_date']);
                            });
                            foreach ($upcoming_fees as $dates) {
                                if (isset($dates['fess_type']) && $dates['fess_type'] === 'fess') {
                                    $amount = $dates['due_amount'];
                                    $due_date = $dates['next_due_date'];
                                    $reminderDate = date('Y-m-d', strtotime("-$reminder_time days", strtotime($due_date)));
                                    if (strtotime($reminderDate) <= strtotime($current_date)) {
                                        $student_token = $this->Notification_model->getpushNotificationStudentAndNameById($branchID, $getStudentinformation[0]['student_id']);
                                        if (!empty($student_token[0]['device_token'])) {
                                            $title = "Tuition Fees Reminder";
                                            $studentName = $student_token[0]['full_name'];
                                            $message = "Dear Parent,\n\n";
                                            $message .= "This is a reminder that your student, $studentName, has tuition fees of $amount due on $due_date. ";

                                            $due_date_obj = new DateTime($due_date);
                                            $current_date_obj = new DateTime($current_date);
                                            $interval = $current_date_obj->diff($due_date_obj);
                                            $days_until_due = $interval->days;

                                            if ($days_until_due === 0) {
                                                $days_until_due_str = 'today';
                                            } else {
                                                $days_until_due_str = 'within ' . $days_until_due . ' days';
                                            }
                                            $message .= "Please ensure the payment of $amount is made $days_until_due_str to avoid any late fees.\n\n";
                                            if (isset($dates['late_fine']) && !empty($dates['late_fine'])) {
                                                if (strtotime($due_date) < strtotime($current_date)) {
                                                    $days_overdue = abs($interval->days);
                                                    $fine_amount = $dates['late_fine'];
                                                    $message .= "Your payment is overdue by $days_overdue days. A late fee of $fine_amount will be added to your payment.\n\n";
                                                }
                                            }
                                            
                                            $message .= "Thank you.\n\nSincerely,\n";
                                            $message .= $branchName[0]['branch_name'] ? "Finance Department of " . $branchName[0]['branch_name'] : "Finance Department";
                                            pushnotificationCommunication($title, $message, $student_token[0]['device_token'], 'NoticeBoard', $branchID);
                                        }
                                    }
                                } else if (isset($dates['fess_type']) && $dates['fess_type'] === 'transport_fess') {
                                    $amount = $dates['due_amount'];
                                    $due_date = $dates['next_due_date'];
                                    $reminderDate = date('Y-m-d', strtotime("-$reminder_time days", strtotime($due_date)));
                                    if (strtotime($reminderDate) <= strtotime($current_date)) {
                                        $student_token = $this->Notification_model->getpushNotificationStudentAndNameById($branchID, $getStudentinformation[0]['student_id']);
                                        if (!empty($student_token[0]['device_token'])) {
                                            $title = "Transport Fees Reminder";
                                            $studentName = $student_token[0]['full_name'];
                                            $message = "Dear Parent,\n\n";
                                            $message .= "This is a reminder that your student, $studentName, has tuition fees of $amount due on $due_date. ";

                                            $due_date_obj = new DateTime($due_date);
                                            $current_date_obj = new DateTime($current_date);
                                            $interval = $current_date_obj->diff($due_date_obj);
                                            $days_until_due = $interval->days;

                                            if ($days_until_due === 0) {
                                                $days_until_due_str = 'today';
                                            } else {
                                                $days_until_due_str = 'within ' . $days_until_due . ' days';
                                            }
                                            $message .= "Please ensure the payment of $amount is made $days_until_due_str to avoid any late fees.\n\n";
                                            if (isset($dates['late_fine']) && !empty($dates['late_fine'])) {
                                                if (strtotime($due_date) < strtotime(date('Y-m-d'))) {
                                                    $days_overdue = abs($interval->days);
                                                    $fine_amount = $dates['late_fine'];
                                                    $message .= "Your payment is overdue by $days_overdue days. A late fee of $fine_amount will be added to your payment.\n\n";
                                                }
                                            }

                                            $message .= "Thank you.\n\nSincerely,\n";
                                            $message .= $branchName[0]['branch_name'] ? "Finance Department of " . $branchName[0]['branch_name'] : "Finance Department";
                                            pushnotificationCommunication($title, $message, $student_token[0]['device_token'], 'NoticeBoard', $branchID);
                                        }
                                    }
                                }
                            }
                            $arr = array('Status' => "Success", 'data' => [], 'msg' => "Successfull");
                        }
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                    }
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
}

