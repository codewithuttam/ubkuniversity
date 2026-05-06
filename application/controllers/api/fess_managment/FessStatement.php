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
class FessStatement extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('FeesCollectionModel');
        $this->load->model('NotificationModel');
        $this->load->model('BranchModel');
        $this->load->model('CommonModel');
        $this->load->helper('main_helper');
        $this->load->helper('fees_helper');
        $this->load->helper('notification_helper');
    }
    /*----------------------------------------DO NOT TOUCH TESTED OKAY-------------------------------------------------------*/
    public function index()
    {
        $fees_helper = new Feeshelper();
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
            try {
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['branchID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $year = $this->input->get('year');
                $month = $this->input->get('month');
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                $years_months = $year . '-' . $month;
                $class = $this->input->get('class_id');
                $section_id = $this->input->get('section_id');
                $batch_id = '';
                $date = $year . '-' . $month . '-01';
                $academy_session_id = $this->input->get('session_id');
                $totalRowsData = $this->FeesCollectionModel->get_courceFeesDue_months_rows($branchID, $years_months, $class);
                $session_details = $this->CommonModel->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
                $session_end = $session_details[0]['end_date'];
                $getFeesDue = $this->FeesCollectionModel->get_courceFeesDue_months($branchID, $years_months, $class);
                $get_feesMasterpayment = array();
                $except_Course_dueStudent_ids = $fees_helper->getStudentExceptCourseDue($totalRowsData['data'], $class, $section_id, $batch_id, $branchID, $date, $session_end, $academy_session_id);
                if ($except_Course_dueStudent_ids) {
                    $total_student_in_due = array_merge($totalRowsData['data'], $except_Course_dueStudent_ids);
                } else {
                    $total_student_in_due = array_merge($totalRowsData['data'], []);
                }
                if (is_array($except_Course_dueStudent_ids) && count($except_Course_dueStudent_ids) > 0) {
                    $get_feesMasterpayment = $this->FeesCollectionModel->searchfeesByFeesMasterStudentIds($total_student_in_due, $class, $section_id, $batch_id, $branchID, $academy_session_id);
                }
                $get_feesMasterpaymentAllPaidStudent = $this->FeesCollectionModel->searchfeesByFeesMasterStudentIdsPaidStudents($total_student_in_due, $class, $section_id, $batch_id, $branchID, $academy_session_id);
                $all_due_array = array_merge($getFeesDue, $get_feesMasterpayment);
                $all_array = array_merge($all_due_array, $get_feesMasterpaymentAllPaidStudent);
                if (count($all_array) > 0) {
                    $total_page = count($all_array) / $perPage;
                    $arr = array('Status' => "Success", "data" => $all_array, 'pagination' => array('current_page' => $page, 'total_pages' => $total_page, 'total_rows' => count($all_array)));
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function searchfeesByClassBatchDueDate()
    {
        $fees_helper = new Feeshelper();
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                $date = $this->input->get('date');
                $class = $this->input->get('class_id');
                $section_id = $this->input->get('section_id');
                $academy_session_id = $this->input->get('session_id');
                $search_keywords = $this->input->get('keywords');
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if (!empty($search_keywords)) {
                    $keywords = str_replace(' ', '', $search_keywords);
                    $studentDataDetails = $this->FeesCollectionModel->serachStudent($branchID, $academy_session_id, $keywords);
                    $total_page = $studentDataDetails['rows'] / $perPage;
                    $arr = array('Status' => "Success", "data" => $studentDataDetails['data'], 'pagination' => array('current_page' => $page, 'total_pages' => $total_page, 'total_rows' => $studentDataDetails['rows']));
                } else {
                    if (empty($date) || empty($class) || $class == 0) {
                        $arr = array('Status' => "Success",  "msg" => REQUIRED_FIELD);
                    } else {
                        $batch_id = $this->input->get('batch_id');
                        $session_details = $this->CommonModel->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
                        $session_end = $session_details[0]['end_date'];
                        $totalRowsData = $this->FeesCollectionModel->searchfeesByClassBatchDueDate_rows($branchID, $date, $class, $section_id, $batch_id, $academy_session_id);
                        $getFeesDue = $this->FeesCollectionModel->searchfeesByClassBatchDueDate($branchID, $date, $class, $section_id, $batch_id, $academy_session_id);
                        $get_feesMasterpayment = array();
                        $except_Course_dueStudent_ids = $fees_helper->getStudentExceptCourseDue($totalRowsData['data'], $class, $section_id, $batch_id, $branchID, $date, $session_end, $academy_session_id);
                        if ($except_Course_dueStudent_ids == '') {
                            $except_Course_dueStudent_ids = [];
                        }
                        $total_student_in_due = array_merge($totalRowsData['data'], $except_Course_dueStudent_ids);
                        if (is_array($except_Course_dueStudent_ids) && count($except_Course_dueStudent_ids) > 0) {
                            $get_feesMasterpayment = $this->FeesCollectionModel->searchfeesByFeesMasterStudentIds($except_Course_dueStudent_ids, $class, $section_id, $batch_id, $branchID, $academy_session_id);
                        }
                        $get_feesMasterpaymentAllPaidStudent = $this->FeesCollectionModel->searchfeesByFeesMasterStudentIdsPaidStudents($total_student_in_due, $class, $section_id, $batch_id, $branchID, $academy_session_id);
                        $current_session_paid = $get_feesMasterpaymentAllPaidStudent['data'];
                        /*-----------------------PREVIOUS YEAR FEES DUE CHECKING START HERE----------------------------------*/
                        $previousFeesArray = array();
                        if (is_array($get_feesMasterpaymentAllPaidStudent['id']) && count($get_feesMasterpaymentAllPaidStudent['id']) > 0 && ($student_history = $this->FeesCollectionModel->student_history_fess_status($get_feesMasterpaymentAllPaidStudent['id'], $academy_session_id))) {
                            foreach ($student_history as $previous_session) {
                                $previous_due = $fees_helper->getStudentExceptCourseDue($totalRowsData['data'], $previous_session['class_id'], $previous_session['section_id'], $batch_id, $branchID, $previous_session['start_date'], $previous_session['end_date'], $previous_session['session_id']);
                                if ($previous_due && count($previous_due) > 0) {
                                    foreach ($previous_due as $pre_val) {
                                        array_push($previousFeesArray, $pre_val);
                                    }
                                }
                            }
                        }
                        $previous_session_due_studentId = array_unique($previousFeesArray);
                        if (count($previous_session_due_studentId) > 0) {
                            $final_all_previous_paid = $this->FeesCollectionModel->searchfeesByFeesMasterStudentIdsPaidStudents($previous_session_due_studentId, $class, $section_id, $batch_id, $branchID, $academy_session_id);
                            $final_all_previous_due = $this->FeesCollectionModel->searchfeesByFeesMasterStudentIdsDueStudents($previous_session_due_studentId, $class, $section_id, $batch_id, $branchID, $academy_session_id);
                            $final_all_paid_witprevious_session = $final_all_previous_paid['data'];
                        } else {
                            $final_all_paid_witprevious_session = $current_session_paid;
                            $final_all_previous_due = $getFeesDue;
                        }

                        /*-----------------------PREVIOUS YEAR FEES DUE CHECKING END HERE----------------------------------*/
                        $all_current_session_due_array = array_merge($getFeesDue, $get_feesMasterpayment);
                        $all_due_array = array_merge($all_current_session_due_array, $final_all_previous_due);
                        $all_array = array_merge($all_due_array, $final_all_paid_witprevious_session);
                        $result = array_values(array_combine(array_column($all_array, 'id'), $all_array));
                        if (count($result) > 0) {
                            $total_page = count($result) / $perPage;
                            $arr = array('Status' => "Success", "data" => $result, 'pagination' => array('current_page' => $page, 'total_pages' => $total_page, 'total_rows' => count($result)));
                        } else {
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                        }
                    }
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function searchfeesByDueDateStatus()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            $due_date = $this->input->get('date');
            $payment_status = $this->input->get('payment_status');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['branchID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->FeesCollectionModel->searchfeesByDueDateStatus_rows($branchID, $due_date, $payment_status);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => INVALID_PAGE_NUMBER
                        );
                    } else {
                        $getFeesDue = $this->FeesCollectionModel->searchfeesByDueDateStatus($branchID, $due_date, $payment_status);
                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $getFeesDue, 'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows));
                        echo json_encode($arr);
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function getStudentFeesDetails()
    {
        $fees_helper = new Feeshelper();
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $isSchool = ($jwtData['role'] == 'school');
                $branchID = $isSchool ? $jwtData['ID'] : $jwtData['branchID'];
                $latedata = $this->CommonModel->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
                $student_id = $params['student_id'];
                $searchDate = $params['search_date'];
                $class = $params['class_id'];
                $academy_session_id = $params['session_id'];
                if (empty($academy_session_id) || empty($student_id) || empty($searchDate) || empty($class) || $class == 0) {
                    $arr = array('Status' => "Success", "msg" => REQUIRED_FIELD);
                } else {
                    $session_details = $this->CommonModel->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
                    $session_end = $session_details[0]['end_date'];
                    $upcoming_fees = $fees_helper->getStudentStudentPaidUpcomingFees($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id);
                    $upcoming_feescount = count($upcoming_fees);
                    if ($this->FeesCollectionModel->searchStudentTransportfees($branchID, $student_id)) {
                        $trasport_fees = $fees_helper->getTransportFeesDue($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id, $upcoming_feescount);
                        foreach ($trasport_fees as $trasportFees) {
                            array_push($upcoming_fees, $trasportFees);
                        }
                    }
                    /*-----------------------CALCULATION FOR PREVIOUS DUES START HERE-------------------------------------------------*/
                    $previousFeesArray = array();
                    if ($student_history = $this->FeesCollectionModel->student_history($student_id, $academy_session_id)) {
                        foreach ($student_history as $key => $previous_session) {
                            $previous_due = $fees_helper->getStudentStudentPaidUpcomingFees($student_id, $previous_session['class_id'], $branchID, $previous_session['start_date'], $previous_session['end_date'], $previous_session['session_id']);
                            if (count($previous_due) > 0) {
                                foreach ($previous_due as $key => $pre_val) {
                                    array_push($previousFeesArray, $pre_val);
                                }
                            }
                        }
                    }
                    foreach ($previousFeesArray as $key => $previous_fees_due) {
                        array_push($upcoming_fees, $previous_fees_due);
                    }
                    /*-----------------------CALCULATION FOR PREVIOUS DUES END HERE-------------------------------------------------*/
                    $getStudentFeesDetailsData = $this->FeesCollectionModel->getStudentFeesDetails($branchID, $student_id);
                    $payment_recipt_data = $this->FeesCollectionModel->getReciptDetailsAdmissionDetails($student_id, $branchID, $academy_session_id);
                    $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                    $getStudentinformation = $this->FeesCollectionModel->getStudentinformation($branchID, $student_id);
                    $getPaidRecipt = $this->FeesCollectionModel->getFeesMasterPaidGroup($branchID, $student_id, $academy_session_id);
                    foreach ($getPaidRecipt as $key => $receipt) {
                        $get_paid = $this->FeesCollectionModel->getFeesMasterPaid($branchID, $class, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
                        $getFeesTrasportPaid = $this->FeesCollectionModel->getFeesTrasportPaid($branchID, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
                        $payment_paid = $this->FeesCollectionModel->paymentHistoryFeesMasterSum($receipt['fees_receipt_id'], $branchID);
                        $total_paid = $payment_paid->total_paid;
                        $total_discount = $payment_paid->total_discount;
                        $getPaidRecipt[$key]["total_paid_amount"] = $total_paid;
                        $getPaidRecipt[$key]["fees_discount"] = $total_discount;
                        if (count($get_paid) > 0) {
                            $getPaidRecipt[$key]["children"] = $get_paid;
                        }
                        if (count($getFeesTrasportPaid) > 0 && count($get_paid) > 0) {
                            foreach ($getFeesTrasportPaid as $transportfess) {
                                array_push($getPaidRecipt[$key]["children"], $transportfess);
                            }
                        }
                        if (count($getFeesTrasportPaid) > 0) {
                            foreach ($getFeesTrasportPaid as $transportfess) {
                                array_push($getPaidRecipt[$key], $transportfess);
                            }
                        }
                    }
                    usort($upcoming_fees, function ($a, $b) {
                        return new DateTime($a['next_due_date']) <=> new DateTime($b['next_due_date']);
                    });
                    $monthlySummary_upcoming = [];
                    $monthMap = [];
                    foreach ($upcoming_fees as $fee) {
                        $monthKey = date('Y-m', strtotime($fee['next_due_date']));

                        if (!isset($monthMap[$monthKey])) {
                            $monthMap[$monthKey] = count($monthlySummary_upcoming);
                            $monthlySummary_upcoming[] = [
                                'titel' => '',
                                'group_name' => '',
                                'id' => strtotime($monthKey),
                                'next_due_date' => $monthKey,
                                'count' => 0,
                                'total_due_amount' => 0.0,
                                'due_amount' => 0,
                                'total_late_fine' => 0,
                                'late_fine' => 0,
                                'children' => []
                            ];
                        }
                        $index = $monthMap[$monthKey];
                        @$monthlySummary_upcoming[$index]['group_name'] .=  $fee['fees_name'] . '-' . $fee['group_name'] . ', ';
                        $monthlySummary_upcoming[$index]['children'][] = $fee;
                        $monthlySummary_upcoming[$index]['count'] += 1;
                        $monthlySummary_upcoming[$index]['total_due_amount'] += $fee['due_amount'];
                        if (!empty($latedata)) {
                            $monthlySummary_upcoming[$index]['total_late_fine'] = $fees_helper->checkfine($latedata[0]['fine_type'], $fee['next_due_date'], $branchID);
                        }
                    }
                    if (count($getStudentinformation) > 0 || count($getStudentFeesDetailsData) || count($upcoming_fees) || count($getPaidRecipt)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success",  "data" => $getStudentinformation, "emi_data" => $getStudentFeesDetailsData, "upcoming_payments" => $monthlySummary_upcoming, "Paid_fees" => $getPaidRecipt, 'payment_recipt_data' => $payment_recipt_data, 'receipt_info' => $receipt_info);
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "failed", 'message' => "No Data Found");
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
    public function studentLedger()
    {
        $fees_helper = new Feeshelper();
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
                $student_id = $this->input->get('student_id');
                $searchDate = date('Y-m-d');
                $academy_session_id = $this->input->get('session_id');
                if (empty($academy_session_id) || empty($student_id) || empty($searchDate)) {
                    $arr = array('Status' => "Success", "msg" => REQUIRED_FIELD);
                } else {
                    $getStudentinformation = $this->FeesCollectionModel->getStudentinformation($branchID, $student_id);
                    $class =    $getStudentinformation[0]['class_id'];
                    $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                    $latedata = $this->CommonModel->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
                    $session_details = $this->CommonModel->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
                    $session_end = $session_details[0]['end_date'];
                    $today = date('Y-m-d');
                    if ($session_end >= $today) {
                        $session_end = date('Y-m-d');
                    }
                    $upcoming_fees = $fees_helper->getstudentLedgerUpcomingReport($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id);
                    $upcoming_feescount = count($upcoming_fees);
                    if ($this->FeesCollectionModel->searchStudentTransportfees($branchID, $student_id)) {
                        $trasport_fees = $fees_helper->getTransportFeesstudentLedger($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id, $upcoming_feescount);
                        foreach ($trasport_fees as $trasportFees) {
                            array_push($upcoming_fees, $trasportFees);
                        }
                    }
                    /*-----------------------CALCULATION FOR PREVIOUS DUES START HERE-------------------------------------------------*/
                    $previousFeesArray = array();
                    if ($student_history = $this->FeesCollectionModel->student_history($student_id, $academy_session_id)) {
                        foreach ($student_history as  $previous_session) {
                            $previous_due = $fees_helper->getstudentLedgerUpcomingReport($student_id, $previous_session['class_id'], $branchID, $previous_session['start_date'], $previous_session['end_date'], $previous_session['session_id']);
                            if (count($previous_due) > 0) {
                                foreach ($previous_due as $pre_val) {
                                    array_push($previousFeesArray, $pre_val);
                                }
                            }
                        }
                    }
                    foreach ($previousFeesArray as  $previous_fees_due) {
                        array_push($upcoming_fees, $previous_fees_due);
                    }
                    /*-----------------------CALCULATION FOR PREVIOUS DUES END HERE-------------------------------------------------*/
                    $payment_recipt_data = $this->FeesCollectionModel->getstudentLeadgerAdmissionDetails($student_id, $academy_session_id);
                    if (!empty($payment_recipt_data)) {
                        $total_admission_payment = 0;
                        $total_admission_discount = 0;
                        $total_admission_payable_amount = $payment_recipt_data[0]['total_payable_amount'];
                        $total_admission_due = 0;
                        $appliedAdmissionReceipts = []; // Track applied receipts for admission
                        
                        foreach ($payment_recipt_data as  $admission_data) {
                            $total_admission_payment += $admission_data['receipt_amount'];
                            
                            // Apply admission discount only once per receipt
                            $receiptNo = $admission_data['receipt_no'];
                            if (!isset($appliedAdmissionReceipts[$receiptNo])) {
                                $total_admission_discount += (float)$admission_data['admission_discount'];
                                $appliedAdmissionReceipts[$receiptNo] = true;
                            }
                        }
                        $total_admission_due = $total_admission_payable_amount - ($total_admission_payment + $total_admission_discount);
                        if ($total_admission_due > 0) {
                            $admission_data = [
                                'payable_amount' => $total_admission_payable_amount,
                                'fees_name' => 'Admission Due',
                                'due_amount' => $total_admission_due,
                                'paid_amount' => ($total_admission_payment + $total_admission_discount),
                                'next_due_date' => $admission_data['next_due_date'],
                                'filiter_date' => $admission_data['next_due_date'],
                                'payment_status' => 'partially_paid'
                            ];
                            array_push($upcoming_fees, $admission_data);
                        }
                    }
                    $getPaidRecipt = $this->FeesCollectionModel->getfeesMasterfees($branchID, $student_id, $academy_session_id, 'ledger');
                   // print_r($getPaidRecipt);exit;
                    $paid_reciept = array();
                    foreach ($getPaidRecipt as  $receipt) {

                        if( $receipt['receipt_type'] == 'book_late_fine'||  $receipt['receipt_type'] == 'store_payment' || $receipt['receipt_type'] == 'partially_paid' ){
                            array_push($paid_reciept, $receipt);
                        }
                        $get_paid = $this->FeesCollectionModel->getFeesMasterPaid($branchID, $class, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
                        $getFeesTrasportPaid = $this->FeesCollectionModel->getFeesTrasportPaid($branchID, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
                        if (count($get_paid) > 0) {
                            foreach ($get_paid as $paid) {
                                array_push($paid_reciept, $paid);
                            }
                        }
                        if (count($getFeesTrasportPaid) > 0) {
                            foreach ($getFeesTrasportPaid as $transportfess) {
                                array_push($paid_reciept, $transportfess);
                            }
                        }
                    }
                    $receiptDueApplied = [];
                    $receiptDiscountApplied = []; // Track applied discounts per receipt
                    foreach ($paid_reciept as $paidKey => $paidRow) {
                        if (!isset($paidRow['receipt_id']) || !isset($paidRow['filiter_date'])) {
                            continue;
                        }
                        
                        $receiptId = (string)$paidRow['receipt_id'];
                        $receiptKey = $receiptId . '|' . (string)$paidRow['filiter_date'];
                        
                        $dueAmount = isset($paidRow['due_amount']) ? (float)$paidRow['due_amount'] : 0.0;
                        $lateFine = isset($paidRow['late_fine']) ? (float)$paidRow['late_fine'] : 0.0;
                        $feesDiscount = isset($paidRow['fees_discount']) ? (float)$paidRow['fees_discount'] : 0.0;
                        $receiptAmount = isset($paidRow['receipt_amount']) ? (float)$paidRow['receipt_amount'] : 0.0;

                        // Handle Discount and Receipt Amount Duplication (Once per receipt ID)
                        if (isset($receiptDiscountApplied[$receiptId])) {
                            if ($feesDiscount > 0) {
                                $paid_reciept[$paidKey]['fees_discount'] = '0.00';
                            }
                            if ($receiptAmount > 0) {
                                $paid_reciept[$paidKey]['receipt_amount'] = '0.00';
                            }
                        } else {
                            $receiptDiscountApplied[$receiptId] = true;
                            if ($feesDiscount > 0) {
                                $paid_reciept[$paidKey]['fees_discount'] = number_format($feesDiscount, 2, '.', '');
                            }
                            if ($receiptAmount > 0) {
                                $paid_reciept[$paidKey]['receipt_amount'] = number_format($receiptAmount, 2, '.', '');
                            }
                        }

                        // Handle Due and Fine Duplication
                        if (isset($receiptDueApplied[$receiptKey])) {
                            if ($dueAmount > 0) {
                                $paid_reciept[$paidKey]['due_amount'] = '0.00';
                            }
                            if ($lateFine > 0) {
                                $paid_reciept[$paidKey]['late_fine'] = '0.00';
                            }
                        } else {
                            $receiptDueApplied[$receiptKey] = true;
                            if ($dueAmount > 0) {
                                $paid_reciept[$paidKey]['due_amount'] = number_format($dueAmount, 2, '.', '');
                            }
                            if ($lateFine > 0) {
                                $paid_reciept[$paidKey]['late_fine'] = number_format($lateFine, 2, '.', '');
                            }
                        }
                    }
                    usort($upcoming_fees, function ($a, $b) {
                        return new DateTime($a['next_due_date']) <=> new DateTime($b['next_due_date']);
                    });
                    $monthlySummary_upcoming = [];
                    $monthMap = [];
                    foreach ($upcoming_fees as $fee) {
                        $monthKey = date('Y-m', strtotime($fee['next_due_date'])); // ✅ FIXED (month-wise)

                        if (!isset($monthMap[$monthKey])) {
                            $monthMap[$monthKey] = count($monthlySummary_upcoming);
                            $monthlySummary_upcoming[] = [
                                'titel' => '',
                                'group_name' => '',
                                'id' => strtotime($monthKey),
                                'next_due_date' => $fee['next_due_date'],
                                'filiter_date' => $fee['next_due_date'],
                                'count' => 0,
                                'due_amount' => 0.0,
                                'amount' => 0.0,
                                'total_late_fine' => 0.0,
                                'payment_type' => 'due'
                            ];
                        }

                        $index = $monthMap[$monthKey];

                        @$monthlySummary_upcoming[$index]['group_name'] .=
                            ($fee['fees_name'] ?? '') . '-' . ($fee['group_name'] ?? '') . ', ';

                        $monthlySummary_upcoming[$index]['count'] += 1;
                        $monthlySummary_upcoming[$index]['due_amount'] += (float)($fee['due_amount'] ?? 0);
                        $monthlySummary_upcoming[$index]['amount'] += (float)($fee['due_amount'] ?? 0);
                        if (!empty($latedata) && isset($fee['fees_name'])) {

                            if (stripos($fee['fees_name'], 'admission') === false) {

                                $fine = $fees_helper->checkfine(
                                    $latedata[0]['fine_type'],
                                    $fee['next_due_date'],
                                    $branchID
                                );
                                $monthlySummary_upcoming[$index]['total_late_fine'] += (float)$fine;
                            }
                        }
                    }
                    $getPaidRecipt_total = array_merge($payment_recipt_data, $paid_reciept);
                    usort($getPaidRecipt_total, function ($a, $b) {
                        return new DateTime($a['filiter_date']) <=> new DateTime($b['filiter_date']);
                    });
                    $total_report = array_merge($monthlySummary_upcoming, $getPaidRecipt_total);
                    $grouped = [];
                    foreach ($total_report as $item) {
                        if (!isset($item['filiter_date'])) {
                            continue;
                        }
                        $monthKey = substr($item['filiter_date'], 0, 7);
                        if (!isset($grouped[$monthKey])) {
                            $grouped[$monthKey] = [
                                'month' => date('F Y', strtotime($monthKey . '-01')), // e.g. "April 2025"
                                'items' => []
                            ];
                        }
                        $grouped[$monthKey]['items'][] = $item;
                    }
                    ksort($grouped);
                    $final = [];
              

                    foreach ($grouped as $monthKey => $group) {

                        $monthDueAmount = 0.0;
                        $monthLateFine = 0.0;
                        $monthPaidAmount = 0.0;
                        $monthDiscount = 0.0; // ✅ NEW

                        foreach ($group['items'] as $item) {

                            $dueAmount = (float)($item['due_amount'] ?? 0);
                            $paidAmount = (float)($item['receipt_amount'] ?? 0);

                            $paidFine  = (float)($item['late_fine'] ?? 0);
                            $dueFine   = (float)($item['total_late_fine'] ?? 0);

                            // ✅ DISCOUNT (handle both types)
                            $discount =
                                (float)($item['fees_discount'] ?? 0) +
                                (float)($item['admission_discount'] ?? 0);

                            // ✅ DUE
                            if (isset($item['payment_type']) && $item['payment_type'] === 'due') {

                                $monthDueAmount += $dueAmount + $dueFine;
                                $monthLateFine += $dueFine;
                            }

                            // ✅ PAID (Includes partially paid and store payments)
                            if (
                                (isset($item['payment_type']) && $item['payment_type'] === 'paid') ||
                                (isset($item['payment_status']) && ($item['payment_status'] === 'partially_paid' || $item['payment_status'] === 'paid')) ||
                                (isset($item['receipt_type']) && $item['receipt_type'] === 'store_payment')
                            ) {
                                // Add remaining balance for partially paid regular fees (exclude admission fees to avoid double counting with "Admission Due")
                                if (isset($item['payment_status']) && $item['payment_status'] === 'partially_paid' && isset($item['fees_name']) && $item['fees_name'] !== 'Admission Fees') {
                                    $monthDueAmount += $dueAmount;
                                }

                                $monthPaidAmount += $paidAmount;
                                $monthLateFine += $paidFine;
                                $monthDiscount += $discount;
                            }
                        }

                        $final[] = [
                            'month' => $group['month'],
                            'due_amount' => number_format($monthDueAmount, 2, '.', ''),
                            'late_fine' => number_format($monthLateFine, 2, '.', ''),
                            'total_paid' => number_format($monthPaidAmount, 2, '.', ''),
                            'total_discount' => number_format($monthDiscount, 2, '.', ''), // ✅ NEW
                            'items' => $group['items']
                        ];
                    }
                    if (!empty($final)) {
                        $grandTotalFine = 0.0;
                        $grandTotalDue = 0.0;
                        $grandTotalPaid = 0.0;
                        foreach ($final as $monthRow) {
                            $grandTotalFine += isset($monthRow['late_fine']) ? (float)$monthRow['late_fine'] : 0.0;
                            $grandTotalDue += isset($monthRow['due_amount']) ? (float)$monthRow['due_amount'] : 0.0;
                            $grandTotalPaid += isset($monthRow['total_paid']) ? (float)$monthRow['total_paid'] : 0.0;
                        }
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'grand_total' => array(
                                array(
                                    'grand_total_fine' => number_format($grandTotalFine, 2, '.', ''),
                                    'grand_total_due' => number_format($grandTotalDue, 2, '.', ''),
                                    'grand_total_paid' => number_format($grandTotalPaid, 2, '.', '')
                                )
                            ),
                            'total_report' => $final,
                            'receipt_info' => $receipt_info,
                            "data" => $getStudentinformation
                        );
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
    // public function studentLedger()
    // {
    //     $fees_helper = new Feeshelper();
    //     $method = $this->input->server('REQUEST_METHOD');
    //     if ($method != 'GET') {
    //         echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
    //         exit;
    //     } else {

    //         $header = $this->input->request_headers();
    //         try {
    //             $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
    //             if ($jwtData['role'] == 'school') {
    //                 $branchID = $jwtData['ID'];
    //             } else {
    //                 $branchID = $jwtData['branchID'];
    //             }
    //             $student_id = $this->input->get('student_id');
    //             $searchDate = date('Y-m-d');
    //             $academy_session_id = $this->input->get('session_id');
    //             if (empty($academy_session_id) || empty($student_id) || empty($searchDate)) {
    //                 $arr = array('Status' => "Success", "msg" => REQUIRED_FIELD);
    //             } else {
    //                 $getStudentinformation = $this->FeesCollectionModel->getStudentinformation($branchID, $student_id);
    //                 $class =    $getStudentinformation[0]['class_id'];
    //                 $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
    //                 $latedata = $this->CommonModel->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
    //                 $session_details = $this->CommonModel->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
    //                 $session_end = $session_details[0]['end_date'];
    //                 $today = date('Y-m-d');
    //                 if ($session_end >= $today) {
    //                     $session_end = date('Y-m-d');
    //                 }
    //                 $upcoming_fees = $fees_helper->getstudentLedgerUpcomingReport($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id);
    //                 $upcoming_feescount = count($upcoming_fees);
    //                 if ($this->FeesCollectionModel->searchStudentTransportfees($branchID, $student_id)) {
    //                     $trasport_fees = $fees_helper->getTransportFeesstudentLedger($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id, $upcoming_feescount);
    //                     foreach ($trasport_fees as $trasportFees) {
    //                         array_push($upcoming_fees, $trasportFees);
    //                     }
    //                 }
    //                 /*-----------------------CALCULATION FOR PREVIOUS DUES START HERE-------------------------------------------------*/
    //                 $previousFeesArray = array();
    //                 if ($student_history = $this->FeesCollectionModel->student_history($student_id, $academy_session_id)) {
    //                     foreach ($student_history as  $previous_session) {
    //                         $previous_due = $fees_helper->getstudentLedgerUpcomingReport($student_id, $previous_session['class_id'], $branchID, $previous_session['start_date'], $previous_session['end_date'], $previous_session['session_id']);
    //                         if (count($previous_due) > 0) {
    //                             foreach ($previous_due as $pre_val) {
    //                                 array_push($previousFeesArray, $pre_val);
    //                             }
    //                         }
    //                     }
    //                 }
    //                 foreach ($previousFeesArray as  $previous_fees_due) {
    //                     array_push($upcoming_fees, $previous_fees_due);
    //                 }
    //                 /*-----------------------CALCULATION FOR PREVIOUS DUES END HERE-------------------------------------------------*/
    //                 $payment_recipt_data = $this->FeesCollectionModel->getstudentLeadgerAdmissionDetails($student_id, $academy_session_id);
    //                 // print_r($payment_recipt_data);exit;
    //                 if (!empty($payment_recipt_data)) {
    //                     $total_admission_payment = 0;
    //                     $total_admission_discount = 0;
    //                     $total_admission_payable_amount = $payment_recipt_data[0]['total_payable_amount'];
    //                     $total_admission_due = 0;
    //                     foreach ($payment_recipt_data as  $admission_data) {
    //                         $total_admission_payment += $admission_data['receipt_amount'];
    //                         $total_admission_discount += $admission_data['admission_discount'];
    //                     }
    //                     $total_admission_due = $total_admission_payable_amount - ($total_admission_payment + $total_admission_discount);
    //                     if ($total_admission_due > 0) {
    //                         $admission_data = [
    //                             'payable_amount' => $total_admission_payable_amount,
    //                             'fees_name' => 'Admission Due',
    //                             'due_amount' => $total_admission_due,
    //                             'paid_amount' => ($total_admission_payment + $total_admission_discount),
    //                             'next_due_date' => $admission_data['next_due_date'],
    //                             'filiter_date' => $admission_data['next_due_date'],
    //                             'payment_status' => 'partially_paid'
    //                         ];
    //                         array_push($upcoming_fees, $admission_data);
    //                     }
    //                 }
    //                 $getPaidRecipt = $this->FeesCollectionModel->getfeesMasterfees($branchID, $student_id, $academy_session_id, 'ledger');
    //                 $paid_reciept = array();
    //                 foreach ($getPaidRecipt as  $receipt) {

    //                     if ($receipt['payment_status'] == 'partially_paid' && $receipt['due_amount'] > 0) {
    //                         $admission_due_arr = [
    //                             'fees_name' => 'Partially paid dues amount of ₹' . ' ' . $receipt['due_amount'] . ' For Receipt No ' . $receipt['receipt_no'],
    //                             'due_amount' => $receipt['due_amount'],
    //                             'next_due_date' => $receipt['next_due_date'],
    //                             'filiter_date' => $receipt['next_due_date'],
    //                         ];
    //                         array_push($upcoming_fees, $admission_due_arr);
    //                     }



    //                     $get_paid = $this->FeesCollectionModel->getFeesMasterPaid($branchID, $class, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
    //                     $getFeesTrasportPaid = $this->FeesCollectionModel->getFeesTrasportPaid($branchID, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
    //                     if (count($get_paid) > 0) {
    //                         foreach ($get_paid as $paid) {
    //                             array_push($paid_reciept, $paid);
    //                         }
    //                     }
    //                     if (count($getFeesTrasportPaid) > 0) {
    //                         foreach ($getFeesTrasportPaid as $transportfess) {
    //                             array_push($paid_reciept, $transportfess);
    //                         }
    //                     }
    //                 }
    //                 $receiptDueApplied = [];
    //                 foreach ($paid_reciept as $paidKey => $paidRow) {
    //                     if (!isset($paidRow['receipt_id']) || !isset($paidRow['filiter_date'])) {
    //                         continue;
    //                     }
    //                     $receiptKey = (string)$paidRow['receipt_id'] . '|' . (string)$paidRow['filiter_date'];
    //                     $dueAmount = isset($paidRow['due_amount']) ? (float)$paidRow['due_amount'] : 0.0;
    //                     $lateFine = isset($paidRow['late_fine']) ? (float)$paidRow['late_fine'] : 0.0;
    //                     if ($dueAmount <= 0 && $lateFine <= 0) {
    //                         continue;
    //                     }
    //                     if (isset($receiptDueApplied[$receiptKey])) {
    //                         if ($dueAmount > 0) {
    //                             $paid_reciept[$paidKey]['due_amount'] = '0.00';
    //                         }
    //                         if ($lateFine > 0) {
    //                             $paid_reciept[$paidKey]['late_fine'] = '0.00';
    //                         }
    //                     } else {
    //                         $receiptDueApplied[$receiptKey] = true;
    //                         if ($dueAmount > 0) {
    //                             $paid_reciept[$paidKey]['due_amount'] = number_format($dueAmount, 2, '.', '');
    //                         }
    //                         if ($lateFine > 0) {
    //                             $paid_reciept[$paidKey]['late_fine'] = number_format($lateFine, 2, '.', '');
    //                         }
    //                     }
    //                 }
    //                 usort($upcoming_fees, function ($a, $b) {
    //                     return new DateTime($a['next_due_date']) <=> new DateTime($b['next_due_date']);
    //                 });
    //                 $monthlySummary_upcoming = [];
    //                 $monthMap = [];
    //                 foreach ($upcoming_fees as $fee) {
    //                     $monthKey = date('Y-m', strtotime($fee['next_due_date'])); // ✅ FIXED (month-wise)

    //                     if (!isset($monthMap[$monthKey])) {
    //                         $monthMap[$monthKey] = count($monthlySummary_upcoming);
    //                         $monthlySummary_upcoming[] = [
    //                             'titel' => '',
    //                             'group_name' => '',
    //                             'id' => strtotime($monthKey),
    //                             'next_due_date' => $fee['next_due_date'],
    //                             'filiter_date' => $fee['next_due_date'],
    //                             'count' => 0,
    //                             'due_amount' => 0.0,
    //                             'amount' => 0.0,
    //                             'total_late_fine' => 0.0,
    //                             'payment_type' => 'due'
    //                         ];
    //                     }

    //                     $index = $monthMap[$monthKey];

    //                     @$monthlySummary_upcoming[$index]['group_name'] .=
    //                         ($fee['fees_name'] ?? '') . '-' . ($fee['group_name'] ?? '') . ', ';

    //                     $monthlySummary_upcoming[$index]['count'] += 1;
    //                     $monthlySummary_upcoming[$index]['due_amount'] += (float)($fee['due_amount'] ?? 0);
    //                     $monthlySummary_upcoming[$index]['amount'] += (float)($fee['due_amount'] ?? 0);
    //                     if (!empty($latedata) && isset($fee['fees_name'])) {

    //                         if (stripos($fee['fees_name'], 'admission') === false) {

    //                             $fine = $fees_helper->checkfine(
    //                                 $latedata[0]['fine_type'],
    //                                 $fee['next_due_date'],
    //                                 $branchID
    //                             );
    //                             $monthlySummary_upcoming[$index]['total_late_fine'] += (float)$fine;
    //                         }
    //                     }
    //                 }
    //                 $getPaidRecipt_total = array_merge($payment_recipt_data, $paid_reciept);
    //                 usort($getPaidRecipt_total, function ($a, $b) {
    //                     return new DateTime($a['filiter_date']) <=> new DateTime($b['filiter_date']);
    //                 });
    //                 $total_report = array_merge($monthlySummary_upcoming, $getPaidRecipt_total);
    //                 $grouped = [];
    //                 foreach ($total_report as $item) {
    //                     if (!isset($item['filiter_date'])) {
    //                         continue;
    //                     }
    //                     $monthKey = substr($item['filiter_date'], 0, 7);
    //                     if (!isset($grouped[$monthKey])) {
    //                         $grouped[$monthKey] = [
    //                             'month' => date('F Y', strtotime($monthKey . '-01')), // e.g. "April 2025"
    //                             'items' => []
    //                         ];
    //                     }
    //                     $grouped[$monthKey]['items'][] = $item;
    //                 }
    //                 ksort($grouped);
    //                 $final = [];
              

    //                 foreach ($grouped as $monthKey => $group) {

    //                     $monthDueAmount = 0.0;
    //                     $monthLateFine = 0.0;
    //                     $monthPaidAmount = 0.0;
    //                     $monthDiscount = 0.0; // ✅ NEW

    //                     foreach ($group['items'] as $item) {

    //                         $dueAmount = (float)($item['due_amount'] ?? 0);
    //                         $paidAmount = (float)($item['paid_amount'] ?? 0);

    //                         $paidFine  = (float)($item['late_fine'] ?? 0);
    //                         $dueFine   = (float)($item['total_late_fine'] ?? 0);

    //                         // ✅ DISCOUNT (handle both types)
    //                         $discount =
    //                             (float)($item['fees_discount'] ?? 0) +
    //                             (float)($item['admission_discount'] ?? 0);

    //                         // ✅ DUE
    //                         if (isset($item['payment_type']) && $item['payment_type'] === 'due') {

    //                             $monthDueAmount += $dueAmount + $dueFine;
    //                             $monthLateFine += $dueFine;
    //                         }

    //                         // ✅ PAID
    //                         if (
    //                             (isset($item['payment_type']) && $item['payment_type'] === 'paid') ||
    //                             (isset($item['payment_status']) && $item['payment_status'] === 'paid')
    //                         ) {

    //                             $monthPaidAmount += $paidAmount + $paidFine;
    //                             $monthLateFine += $paidFine;

    //                             // ✅ ADD DISCOUNT
    //                             $monthDiscount += $discount;
    //                         }
    //                     }

    //                     $final[] = [
    //                         'month' => $group['month'],
    //                         'due_amount' => number_format($monthDueAmount, 2, '.', ''),
    //                         'late_fine' => number_format($monthLateFine, 2, '.', ''),
    //                         'total_paid' => number_format($monthPaidAmount, 2, '.', ''),
    //                         'total_discount' => number_format($monthDiscount, 2, '.', ''), // ✅ NEW
    //                         'items' => $group['items']
    //                     ];
    //                 }
    //                 if (!empty($final)) {
    //                     $grandTotalFine = 0.0;
    //                     $grandTotalDue = 0.0;
    //                     $grandTotalPaid = 0.0;
    //                     foreach ($final as $monthRow) {
    //                         $grandTotalFine += isset($monthRow['late_fine']) ? (float)$monthRow['late_fine'] : 0.0;
    //                         $grandTotalDue += isset($monthRow['due_amount']) ? (float)$monthRow['due_amount'] : 0.0;
    //                         $grandTotalPaid += isset($monthRow['total_paid']) ? (float)$monthRow['total_paid'] : 0.0;
    //                     }
    //                     http_response_code('200');
    //                     $arr = array(
    //                         'Status' => "Success",
    //                         'grand_total' => array(
    //                             array(
    //                                 'grand_total_fine' => number_format($grandTotalFine, 2, '.', ''),
    //                                 'grand_total_due' => number_format($grandTotalDue, 2, '.', ''),
    //                                 'grand_total_paid' => number_format($grandTotalPaid, 2, '.', '')
    //                             )
    //                         ),
    //                         'total_report' => $final,
    //                         'receipt_info' => $receipt_info,
    //                         "data" => $getStudentinformation
    //                     );
    //                 }
                    
                    
                    
    //             }
    //             echo json_encode($arr);
    //         } catch (Exception $e) {
    //             http_response_code('401');
    //             echo json_encode(array("status" => false, "message" => $e->getMessage()));
    //             exit;
    //         }
    //     }
    // }

    public function collect_payment()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $postData = $params['arg'];
            $header = $this->input->request_headers();
            $emi_id = $postData['emi_id'];
            $payment_type = $postData['payment_type'];
            $student_id = $postData['student_id'];
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $role_type = 'Branch_manager';
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $role_type = 'Employee';
                }
                if (empty($emi_id) || empty($payment_type) || empty($student_id)) {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Success",
                        'data' => [],
                        "msg" => REQUIRED_FIELD
                    );
                    echo json_encode($arr);
                    exit;
                } else {

                    $collect_fess = array(
                        'payment_mode' => $postData['payment_type'],
                        'notes' => $postData['notes'],
                        'attchement' => $postData['attchement'],
                        'emi_discount' => $postData['emi_discount'],
                        'status' => 'paid',
                        'payment_date' => date('Y-m-d H:i:s'),
                    );
                    if ($this->FeesCollectionModel->collect_payment($emi_id, $student_id, $collect_fess)) {
                        $payment_recipt_data = $this->FeesCollectionModel->getEmiDetails($emi_id, $branchID, $student_id);
                        $payment_reciept = array(
                            'receipt_no' => receiptNumber($branchID),
                            'Fees_info' => $payment_recipt_data[0]['Fees_info'],
                            'fees_discount' => $payment_recipt_data[0]['emi_discount'],
                            'receipt_amount' => $payment_recipt_data[0]['emi_amount'],
                            'receipt_date' => date('Y-m-d'),
                            'recived_by' => $staffID,
                            'role_type' => $role_type,
                            'payment_mode' => $postData['payment_type'],
                            'fk_student_id' => $student_id,
                            'fk_branchID' => $branchID,
                            'receipt_type' => 'Course_fees',
                            'payment_status' => 'paid',
                            'fk_emi_id' => $emi_id
                        );
                        if ($this->FeesCollectionModel->add_receipt_transction($payment_reciept)) {
                            $branchName = $this->BranchModel->getBranchDetails($branchID);
                            $student_token = $this->NotificationModel->getpushNotificationStudentAndNameById($branchID, $student_id);
                            if (!empty($student_token)) {
                                $payment_date = date('Y-m-d');
                                $title = "Payment Successful";
                                $message = "Dear Parent,\n\nThis is to inform you that a payment of {$postData['amount']} has been successfully received for {$student_token[0]['full_name']}. The payment was made using {$postData['payment_type']} on {$payment_date}. The receipt number for the transaction is {$payment_reciept['receipt_no']}.\n\nThank you.\n\nSincerely,\n";
                                $message .= $branchName[0]['branch_name'] ? $branchName[0]['branch_name'] : "Principal";
                                pushnotificationCommunication($title, $message, $student_token[0]['device_token'], 'NoticeBoard', $branchID);
                                $notification_data = array(
                                    "student_id" => $student_id,
                                    "fk_branchID" => $branchID,
                                    "type" => 'student',
                                    "message" => $message,
                                    "title" => $title
                                );
                                $this->CommonModel->data_insert('notification_table', $notification_data);
                            }
                            http_response_code('200');
                            $arr = array('Status' => "Success", "data" => $payment_reciept);
                        } else {
                            http_response_code('400');
                            $arr = array('Status' => "failed", "data" => []);
                        }
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "failed", "data" => []);
                    }
                    echo json_encode($arr);
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function collectFessmasterPayment()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $postData = $params['arg'];
            $fees_data = json_decode($postData['data'], true);
            $header = $this->input->request_headers();
            $payment_type = $postData['payment_type'];
            $student_id = $postData['student_id'];

            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $role_type = 'Branch_manager';
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $role_type = 'Employee';
                }
                $academy_session_id = $postData['session_id'];;
                if (empty($payment_type) || empty($student_id) || empty($academy_session_id)) {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => REQUIRED_FIELD
                    );
                    echo json_encode($arr);
                    exit;
                } else {
                    $due_amount = $postData['main_amount'] - ($postData['amount'] + $postData['emi_discount']);
                    if ($due_amount == 0) {
                        $payment_status = 'paid';
                    } else {
                        $payment_status = 'partially_paid';
                    }
                    $payment_reciept = array(
                        'receipt_no' => receiptNumber($branchID),
                        'Fees_info' => 'fess master payment',
                        'total_fine' => $postData['total_fine'],
                        'fine_details' => $postData['fine_details'],
                        'fees_discount' => $postData['emi_discount'],
                        'due_amount' => $due_amount,
                        'receipt_amount' => $postData['amount'],
                        'total_payable_amount' => $postData['main_amount'],
                        'receipt_date' => $postData['receipt_date'] ?? date('Y-m-d'),
                        'next_due_date' => @$postData['next_due_date'],
                        'fk_student_id' => $student_id,
                        'fk_branchID' => $branchID,
                        'receipt_type' => 'Fees_master',
                        'payment_mode' => $postData['payment_type'],
                        'notes' => $postData['notes'],
                        'recived_by' => $staffID,
                        'role_type' => $role_type,
                        'payment_status' => $payment_status,
                        'academy_session_id' => $academy_session_id,
                        'fk_emi_id' => 0
                    );
                    if ($fees_recipt_id = $this->FeesCollectionModel->collectFessmasterPayment($student_id, $payment_reciept, $fees_data)) {
                        $branchName = $this->BranchModel->getBranchDetails($branchID);
                        $student_token = $this->NotificationModel->getpushNotificationStudentAndNameById($branchID, $student_id);
                        if (!empty($student_token)) {
                            $payment_date = date('Y-m-d');
                            $title = "Payment Successful";
                            $message = "Dear Parent,\n\nThis is to inform you that a payment of {$postData['amount']} has been successfully received for {$student_token[0]['full_name']}. The payment was made using {$postData['payment_type']} on {$payment_date}. The receipt number for the transaction is {$payment_reciept['receipt_no']}.\n\nThank you.\n\nSincerely,\n";
                            $message .= $branchName[0]['branch_name'] ? $branchName[0]['branch_name'] : "Principal";
                            pushnotificationCommunication($title, $message, $student_token[0]['device_token'], 'NoticeBoard', $branchID);
                            $notification_data = array(
                                "student_id" => $student_id,
                                "fk_branchID" => $branchID,
                                "type" => 'student',
                                "message" => $message,
                                "title" => $title
                            );
                            $this->CommonModel->data_insert('notification_table', $notification_data);
                        }
                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $fees_recipt_id);
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "failed", 'message' => PLEASE_TRY_AGAIN);
                    }

                    echo json_encode($arr);
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function payment_recipt()
    {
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
                $active_session = $jwtData['active_session'];
                $admission_id = $this->input->get('admission_id');
                if (empty($admission_id) || empty($branchID)) {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => REQUIRED_FIELD
                    );
                } else {
                    if ($payment_recipt_data = $this->FeesCollectionModel->getReciptDetails($admission_id, $active_session)) {
                        $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                        $paymentHistory = $this->FeesCollectionModel->paymentHistory($admission_id, $branchID);
                        $receipt_settings = $this->FeesCollectionModel->receipt_settings($branchID);
                        http_response_code('200');
                        $arr = array('Status' => "Success", "paymentInfo" => $payment_recipt_data, 'paymentHistory' => $paymentHistory, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings);
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "failed", "data" => []);
                    }
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('400');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function getReciptDetailsFeesMaster()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['branchID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $active_session = $jwtData['active_session'];
                $receipt_id = $this->input->get('receipt_id');
                $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                $receipt_settings = $this->FeesCollectionModel->receipt_settings($branchID);
                if (empty($receipt_id) || empty($branchID)) {
                    http_response_code('500');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => REQUIRED_FIELD
                    );
                } else {
                    $trsportFees = false;
                    if ($payment_recipt_data = $this->FeesCollectionModel->getReciptDetailsFeesMaster($receipt_id, $branchID, $active_session)) {
                        $getFeesTrasportPaid = $this->FeesCollectionModel->getFeesTrasportPaidPrint($branchID, $receipt_id, $active_session);
                        $paymentHistory = $this->FeesCollectionModel->paymentHistoryFeesMaster($receipt_id, $branchID);
                        if (count($getFeesTrasportPaid) > 0) {
                            foreach ($getFeesTrasportPaid as $transportfess) {
                                array_push($payment_recipt_data, $transportfess);
                            }
                        }
                        http_response_code('200');
                        $arr = array('Status' => "Success", "trsportFees" => $trsportFees,  'paymentHistory' => $paymentHistory,  "paymentInfo" => $payment_recipt_data, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings);
                        echo json_encode($arr);
                        exit;
                    } else {
                        $getFeesTrasportPaid = $this->FeesCollectionModel->getFeesTrasportPaidPrint($branchID, $receipt_id, $active_session);
                        $paymentHistory = $this->FeesCollectionModel->paymentHistoryFeesMaster($receipt_id, $branchID);
                        if (count($getFeesTrasportPaid) > 0) {
                            $arr = array('Status' => "Success", "trsportFees" => $trsportFees, 'paymentHistory' => $paymentHistory, "paymentInfo" => $getFeesTrasportPaid, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings);
                        } else {
                            $arr = array('Status' => "failed", "data" => []);
                        }
                        echo json_encode($arr);
                        exit;
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function PartiallyPaidRecipt()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['branchID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $receipt_id = $this->input->get('receipt_id');
                $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                $receipt_settings = $this->FeesCollectionModel->receipt_settings($branchID);
                if (empty($receipt_id) || empty($branchID)) {
                    http_response_code('500');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => REQUIRED_FIELD
                    );
                } else {
                    if ($payment_recipt_data = $this->FeesCollectionModel->PartiallyPaidRecipt($receipt_id, $branchID)) {

                        $arr = array('Status' => "Success", 'paymentHistory' => [], "paymentInfo" => $payment_recipt_data, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings);
                        echo json_encode($arr);
                        exit;
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function getReciptDetailsStore()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['branchID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }

                $receipt_id = $this->input->get('receipt_id');
                if (empty($receipt_id) || empty($branchID)) {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => REQUIRED_FIELD
                    );
                } else {
                    if ($payment_recipt_data = $this->FeesCollectionModel->getReciptDetailsStore($receipt_id, $branchID)) {
                        $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                        $receipt_settings = $this->FeesCollectionModel->receipt_settings($branchID);
                        http_response_code('200');
                        $arr = array('Status' => "Success", "paymentInfo" => $payment_recipt_data, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings);
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "failed", "data" => []);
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
    public function getaddmissionFees()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['branchID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $active_session = $this->input->get('session_id');

                $class_id = $this->input->get('class_id');
                $student_cat_id = $this->input->get('student_cat_id');
                if (empty($class_id) || empty($branchID) || empty($student_cat_id)) {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => REQUIRED_FIELD
                    );
                } else {
                    $total_fees = 0;
                    if ($admission_fees = $this->FeesCollectionModel->getaddmissionFees($branchID, $student_cat_id, $class_id, $active_session)) {
                        foreach ($admission_fees as $val) {
                            $total_fees += $val['amount'];
                        }

                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $admission_fees, "total_fees" => $total_fees);
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "failed", "data" => []);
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
    public function PartiallyPaid()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $postData = $params['arg'];
            $header = $this->input->request_headers();
            $payment_type = $postData['payment_type'];
            $admission_id = $postData['admission_id'];
            $student_id = $postData['student_id'];
            $next_due_date = $postData['next_due_date'];
            $receipt_date = $postData['receipt_date'];
            $recipt_id = $postData['recipt_id'];
            $due_amount = $postData['dueamount'];
            $academy_session_id = $postData['session_id'];
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $role_type = 'Branch_manager';
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $role_type = 'Employee';
                }
                if (empty($payment_type) || empty($admission_id) || empty($academy_session_id) || empty($student_id)) {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => REQUIRED_FIELD
                    );
                    echo json_encode($arr);
                    exit;
                } else {
                    if ($due_amount == 0) {
                        $payment_status = 'paid';
                    } else {
                        $payment_status = 'partially_paid';
                    }

                    $payment_reciept = array(
                        'receipt_no' => receiptNumber($branchID),
                        'Fees_info' => 'Partially Paid',
                        'fees_discount' => $postData['discount'],
                        'receipt_amount' => $postData['amount'],
                        'due_amount' => $due_amount,
                        'receipt_date' => $receipt_date,
                        'next_due_date' => $next_due_date,
                        'fk_student_id' => $student_id,
                        'fk_branchID' => $branchID,
                        'receipt_type' => 'Course_fees',
                        'payment_mode' => $postData['payment_type'],
                        'addmission_id' => $postData['admission_id'],
                        'recived_by' => $staffID,
                        'role_type' => $role_type,
                        'payment_status' => $payment_status,
                        'academy_session_id' => $academy_session_id,
                        'fk_emi_id' => 0
                    );
                    if ($fees_recipt_id = $this->FeesCollectionModel->PartiallyPaid($student_id, $payment_reciept, $recipt_id)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $fees_recipt_id);
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "failed", 'message' => PLEASE_TRY_AGAIN);
                    }

                    echo json_encode($arr);
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function PartiallyPaidFeesMaster()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            if (!is_array($params) || !isset($params['arg']) || !is_array($params['arg'])) {
                http_response_code('400');
                echo json_encode(array('Status' => "Failed", 'msg' => 'invalid request body'));
                exit;
            }
            $postData = $params['arg'];
            $header = $this->input->request_headers();
            $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
            $payment_type_raw = isset($postData['payment_type']) ? $postData['payment_type'] : '';
            $payment_type = is_string($payment_type_raw) ? trim($payment_type_raw) : '';
            if (strlen($payment_type) > 32) {
                $payment_type = substr($payment_type, 0, 32);
            }
            $recipt_raw = isset($postData['recipt_id']) ? $postData['recipt_id'] : 0;
            $recipt_id = is_numeric($recipt_raw) ? intval($recipt_raw) : 0;
            $parent_recipt_raw = isset($postData['parent_recipt_id']) ? $postData['parent_recipt_id'] : 0;
            $parent_recipt_id = is_numeric($parent_recipt_raw) ? intval($parent_recipt_raw) : 0;
            $student_raw = isset($postData['student_id']) ? $postData['student_id'] : 0;
            $student_id = is_numeric($student_raw) ? intval($student_raw) : 0;
            $academy_session_raw = isset($postData['session_id']) ? $postData['session_id'] : 0;
            $academy_session_id = is_numeric($academy_session_raw) ? intval($academy_session_raw) : 0;
            $due_amount_raw = isset($postData['dueamount']) ? $postData['dueamount'] : 0;
            $due_amount = is_numeric($due_amount_raw) ? floatval($due_amount_raw) : 0.0;
            $receipt_date = $postData['receipt_date'];

            if ($due_amount < 0) {
                $due_amount = 0.0;
            }

            try {
                if ($auth === '') {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => INVALID_TOKEN));
                    exit;
                }
                $jwtData = $this->objOfJwt->DecodeToken($auth);
                if ($jwtData['role'] == 'school') {
                    $staffID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                    $branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
                    $role_type = 'Branch_manager';
                } else {
                    $staffID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                    $branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
                    $role_type = 'Employee';
                }
                if ($branchID <= 0) {
                    http_response_code('400');
                    echo json_encode(array('Status' => "Failed", 'msg' => INVALID_BRANCH_ID));
                    exit;
                }
                if ($payment_type === '' || $recipt_id <= 0 || $student_id <= 0 || $academy_session_id <= 0) {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => REQUIRED_FIELD
                    );
                    echo json_encode($arr);
                    exit;
                } else {
                    $amount_raw = isset($postData['amount']) ? $postData['amount'] : 0;
                    $amount = is_numeric($amount_raw) ? floatval($amount_raw) : 0.0;
                    if ($amount < 0) {
                        $amount = 0.0;
                    }
                    $discount_raw = isset($postData['discount']) ? $postData['discount'] : 0;
                    $discount = is_numeric($discount_raw) ? floatval($discount_raw) : 0.0;
                    if ($discount < 0) {
                        $discount = 0.0;
                    }
                    if ($amount < $discount) {
                        $discount = $amount;
                    }
                    if ($due_amount == 0) {
                        $payment_status = 'paid';
                        $next_due_date = date('Y-m-d');
                    } else {
                        $payment_status = 'partially_paid';
                        $next_due_date_raw = isset($postData['next_due_date']) ? $postData['next_due_date'] : '';
                        $next_due_date = is_string($next_due_date_raw) ? trim($next_due_date_raw) : '';
                        if ($next_due_date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $next_due_date)) {
                            http_response_code('400');
                            echo json_encode(array('Status' => "Failed", 'msg' => 'invalid next due date'));
                            exit;
                        }
                    }
                    $payment_reciept = array(
                        'receipt_no' => receiptNumber($branchID),
                        'Fees_info' => 'Partially Paid',
                        'fees_discount' => $discount,
                        'receipt_amount' => $amount,
                        'total_payable_amount' => $amount,
                        'next_due_date' => $next_due_date,
                        'due_amount' => $due_amount,
                        'receipt_date' => $receipt_date,
                        'fk_student_id' => $student_id,
                        'fk_branchID' => $branchID,
                        'receipt_type' => 'partially_paid',
                        'payment_mode' => $payment_type,
                        'academy_session_id' => $academy_session_id,
                        'parent_recipt_id' => $recipt_id,
                        'recived_by' => $staffID,
                        'role_type' => $role_type,
                        'payment_status' => $payment_status,
                        'fk_emi_id' => 0
                    );


                    if ($fees_recipt_id = $this->FeesCollectionModel->PartiallyPaidFeesMaster($student_id, $payment_reciept, $parent_recipt_id)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $fees_recipt_id);
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "failed", 'message' => '!ohh someting went Wrong please try Again');
                    }

                    echo json_encode($arr);
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function getStudenttranstionlog()
    {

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
                $student_id = $this->input->get('student_id');
                $getStudentinformation = $this->FeesCollectionModel->getStudentinformation($branchID, $student_id);
                $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                $payment_log = $this->FeesCollectionModel->getStudenttranstionlog($student_id, $branchID);
                http_response_code('200');
                $arr = array('Status' => "Success", "payment_log" => $payment_log, 'receipt_info' => $receipt_info, "data" => $getStudentinformation);
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function branchHeader()
    {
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
                $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                http_response_code('200');
                $arr = array('Status' => "Success", 'receipt_info' => $receipt_info);
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function addFine()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
                if ($auth === '') {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => INVALID_TOKEN));
                    exit;
                }
                $jwtData = $this->objOfJwt->DecodeToken($auth);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $fine_amount_raw = $this->input->post('fine_amount');
                $fine_amount = is_numeric($fine_amount_raw) ? floatval($fine_amount_raw) : -1;
                $fine_type_raw = $this->input->post('fine_type');
                $fine_type = is_string($fine_type_raw) ? trim($fine_type_raw) : '';
                if (strlen($fine_type) > 32) {
                    $fine_type = substr($fine_type, 0, 32);
                }
                $start_days_raw = $this->input->post('fine_start_after_nodays');
                $fine_start_after_nodays = is_numeric($start_days_raw) ? intval($start_days_raw) : -1;
                $to_days_raw = $this->input->post('to_days');
                $to_days = is_numeric($to_days_raw) ? intval($to_days_raw) : -1;
                if ($fine_amount < 0 || $fine_start_after_nodays < 0 || $to_days < 0 || $fine_type === '') {
                    http_response_code('400');
                    echo json_encode(array('Status' => "Failed", 'message' => 'please entered all required field'));
                    exit;
                }
                if ($fine_amount > 100000) {
                    $fine_amount = 100000;
                }
                if ($fine_start_after_nodays > 365) {
                    $fine_start_after_nodays = 365;
                }
                if ($to_days > 365) {
                    $to_days = 365;
                }
                $arr = array(
                    'fine_amount' => $fine_amount,
                    'fine_type' => $fine_type,
                    'fine_start_after_nodays' => $fine_start_after_nodays,
                    'to_days' => $to_days,
                    'fk_branchID' => $branchID,
                    'created_at' => date('Y-m-d H:i:s'),
                );
                if ($this->CommonModel->data_insert('manage_fine', $arr)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'message' => 'Fine Added Successfully');
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", 'message' => '!ohh someting went Wrong please try Again');
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function editFine()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
                if ($auth === '') {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => "Authorization header missing"));
                    exit;
                }
                $jwtData = $this->objOfJwt->DecodeToken($auth);
                $isSchool = ($jwtData['role'] == 'school');
                $branchID = 0;
                $branchIdRaw = $isSchool ? (isset($jwtData['ID']) ? $jwtData['ID'] : null) : (isset($jwtData['branchID']) ? $jwtData['branchID'] : null);
                if (is_numeric($branchIdRaw)) {
                    $branchID = intval($branchIdRaw);
                }
                if ($branchID <= 0) {
                    http_response_code('400');
                    echo json_encode(array('Status' => 'failed', 'message' => INVALID_BRANCH_ID));
                    exit;
                }

                $fine_id_raw = $this->input->post('fine_id');
                $fine_id = is_numeric($fine_id_raw) ? intval($fine_id_raw) : 0;
                if ($fine_id <= 0) {
                    http_response_code('400');
                    echo json_encode(array('Status' => 'failed', 'message' => REQUIRED_FIELD));
                    exit;
                }
                $fine_amount_raw = $this->input->post('fine_amount');
                $fine_amount = is_numeric($fine_amount_raw) ? floatval($fine_amount_raw) : -1;
                $fine_type_raw = $this->input->post('fine_type');
                $fine_type = is_string($fine_type_raw) ? trim($fine_type_raw) : '';
                if (strlen($fine_type) > 32) {
                    $fine_type = substr($fine_type, 0, 32);
                }
                $start_days_raw = $this->input->post('fine_start_after_nodays');
                $fine_start_after_nodays = is_numeric($start_days_raw) ? intval($start_days_raw) : -1;
                $to_days_raw = $this->input->post('to_days');
                $to_days = is_numeric($to_days_raw) ? intval($to_days_raw) : -1;
                if ($fine_amount < 0 || $fine_start_after_nodays < 0 || $to_days < 0 || $fine_type === '') {
                    http_response_code('400');
                    echo json_encode(array('Status' => "Failed", 'message' => 'please entered all required field'));
                    exit;
                }
                if ($fine_amount > 100000) {
                    $fine_amount = 100000;
                }
                if ($fine_start_after_nodays > 365) {
                    $fine_start_after_nodays = 365;
                }
                if ($to_days > 365) {
                    $to_days = 365;
                }
                $arr = array(
                    'fine_amount' => $fine_amount,
                    'fine_type' => $fine_type,
                    'fine_start_after_nodays' => $fine_start_after_nodays,
                    'to_days' => $to_days,
                    'updated_at' => date('Y-m-d H:i:s'),
                );
                $where = array('id' => $fine_id, 'fk_branchID' => $branchID);
                if ($this->CommonModel->data_update('manage_fine', $arr, $where)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'message' => 'Fine Updated Successfully');
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", 'message' => PLEASE_TRY_AGAIN);
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function    getfineDetailsById()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $isSchool = ($jwtData['role'] == 'school');
                $branchID = $isSchool ? $jwtData['ID'] : $jwtData['branchID'];
                $fine_id = $this->input->get('fine_id');
                if (empty($fine_id)) {
                    http_response_code('400');
                    echo json_encode(array('Status' => 'failed', 'message' => 'Fine ID is required'));
                    exit;
                }
                $where = array('id' => $fine_id, 'fk_branchID' => $branchID);
                $fine_details = $this->CommonModel->fetch_all_table_new('manage_fine', $where);
                if (empty($fine_details)) {
                    http_response_code('400');
                    echo json_encode(array('Status' => 'failed', 'message' => PLEASE_TRY_AGAIN));
                    exit;
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "data" => $fine_details);
                    echo json_encode($arr);
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }


    public function getfineList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $isSchool = ($jwtData['role'] == 'school');
                $branchID = $isSchool ? $jwtData['ID'] : $jwtData['branchID'];
                $arr = array(
                    'fk_branchID' => $branchID,
                );
                $fine_list = $this->CommonModel->fetch_all_table_new('manage_fine', $arr);
                http_response_code('200');
                $arr = array('Status' => "Success", "data" => $fine_list, 'pagination' => array('current_page' => 1, 'total_pages' => 1, 'total_rows' => count($fine_list)));
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function deleteFine($fine_id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $isSchool = ($jwtData['role'] == 'school');
                $branchID = $isSchool ? $jwtData['ID'] : $jwtData['branchID'];
                if (empty($fine_id)) {
                    http_response_code('400');
                    echo json_encode(array('Status' => 'failed', 'message' => 'Fine ID is required'));
                    exit;
                }
                $arr = array(
                    'fk_branchID' => $branchID,
                );
                $where = array('id' => $fine_id, 'fk_branchID' => $branchID);
                if ($this->CommonModel->data_remove('manage_fine', $where)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'message' => 'Fine Deleted Successfully');
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", 'message' => '!ohh something went Wrong please try Again');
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
