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
class FessStatement extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('FeesCollectionModel');
        $this->load->model('NotificationModel');
        $this->load->model('BranchModel');
        $this->load->model('CommonModel');
        $this->load->model('Account_model');
        $this->load->library('AccountingService');
        $this->load->library('FeesAccountingService');
        $this->load->helper('main_helper');
        $this->load->helper('fees_helper');
        $this->load->helper('notification_helper');
    }
    /*----------------------------------------DO NOT TOUCH TESTED OKAY-------------------------------------------------------*/
    public function index()
    {

        $this->validateRequest('GET');
        $fees_helper = new Feeshelper();
        $header = $this->input->request_headers();
        $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
        try {
            $branchID = $jwtData['branchID'];

            $year = $this->input->get('year');
            $month = $this->input->get('month');
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $years_months = $year . '-' . $month;
            $class = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $batch_id = '';
            $date = $year . '-' . $month . '-01';
            $academy_session_id = $jwtData['active_session'];      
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
             $this->response(401, $e->getMessage());
        }
    }
    public function searchfeesByClassBatchDueDate()
    {
        $fees_helper = new Feeshelper();
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $date = $this->input->get('date');
            $class = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $academy_session_id = $jwtData['active_session'];      
            $search_keywords = $this->input->get('keywords');
            $branchID = $jwtData['branchID'];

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
            return;
        } catch (Exception $e) {
             $this->response(401, $e->getMessage());
        }
    }
    public function searchfeesByDueDateStatus()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $due_date = $this->input->get('date');
            $payment_status = $this->input->get('payment_status');
            $branchID = $jwtData['branchID'];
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
                }
            }
            echo json_encode($arr);
            return;
        } catch (Exception $e) {
             $this->response(401, $e->getMessage());
        }
    }
    public function getStudentFeesDetails()
    {
        $fees_helper = new Feeshelper();
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            die;
        } else {
            $params   = $this->getJsonBody();
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $isSchool = ($jwtData['role'] == 'school');
                $branchID = $isSchool ? $jwtData['ID'] : $jwtData['branchID'];
                $latedata = $this->CommonModel->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
                $fee_receipt_setting = $this->FeesCollectionModel->receipt_settings($branchID);
                $previois_fees = $fee_receipt_setting[0]['previois_fees'];
                $groupByMonth = $fee_receipt_setting[0]['monthly_sort'] ?? 1;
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
                     $getpreviousPaidRecipt=[];
                    if ($previois_fees == 1) {
                        $previousFeesArray = array();
                        if ($student_history = $this->FeesCollectionModel->student_history($student_id, $academy_session_id)) {
                            foreach ($student_history as $key => $previous_session) {
                                $previous_due = $fees_helper->getStudentStudentPaidUpcomingFees($student_id, $previous_session['class_id'], $branchID, $previous_session['start_date'], $previous_session['end_date'], $previous_session['session_id']);
                                if (count($previous_due) > 0) {
                                    foreach ($previous_due as $pre_val) {
                                        array_push($previousFeesArray, $pre_val);
                                    }
                                    
                                }
                            }
                             $getpreviousPaidRecipt = $this->getPaidReceiptWithChildren($branchID, $class, $student_id, $previous_session['session_id']);
                        }
                        foreach ($previousFeesArray as $key => $previous_fees_due) {
                            array_push($upcoming_fees, $previous_fees_due);
                        }
                    }

                    /*-----------------------CALCULATION FOR PREVIOUS DUES END HERE-------------------------------------------------*/
                    $getStudentFeesDetailsData = $this->FeesCollectionModel->getStudentFeesDetails($branchID, $student_id);
                    $payment_recipt_data = $this->FeesCollectionModel->getReciptDetailsAdmissionDetails($student_id, $branchID, $academy_session_id);
                    $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));

                    $getStudentinformation = $this->FeesCollectionModel->getStudentinformation($branchID, $student_id);
                    $getPaidRecipt = $this->getPaidReceiptWithChildren($branchID, $class, $student_id, $academy_session_id);
                    $getPaidRecipt = array_merge($getPaidRecipt, $getpreviousPaidRecipt);
                    usort($upcoming_fees, function ($a, $b) {
                        return new DateTime($a['next_due_date']) <=> new DateTime($b['next_due_date']);
                    });
                    $monthlySummary_upcoming = [];
                    $monthMap = [];
                    // Month-wise grouping switch: request param `group_by_month` wins, else the branch
                    // receipt setting `group_fees_by_month`, else default ON (1 = group, 0 = one row per fee).
                    if (isset($groupByMonth)) {
                        $groupByMonth = (int) $groupByMonth === 1;
                    } else {
                        $groupByMonth = ($fee_receipt_setting[0]['group_fees_by_month'] ?? 1) != 0;
                    }
                    foreach ($upcoming_fees as $feeIndex => $fee) {
                        $monthKey = date('Y-m', strtotime($fee['next_due_date']));
                        $groupKey = $groupByMonth ? $monthKey : $monthKey . '#' . $feeIndex;

                        if (!isset($monthMap[$groupKey])) {
                            $monthMap[$groupKey] = count($monthlySummary_upcoming);
                            $monthlySummary_upcoming[] = [
                                'titel' => '',
                                'group_name' => '',
                                'id' => strtotime($monthKey) + ($groupByMonth ? 0 : count($monthlySummary_upcoming)),
                                'next_due_date' => $monthKey,
                                'count' => 0,
                                'total_due_amount' => 0.0,
                                'due_amount' => 0,
                                'total_late_fine' => 0,
                                'late_fine' => 0,
                                'children' => []
                            ];
                        }
                        $index = $monthMap[$groupKey];
                        if ($groupByMonth) {
                            @$monthlySummary_upcoming[$index]['group_name'] .=  $fee['fees_name'] . '-' . $fee['group_name'] . ', ';
                        } else {
                            $monthlySummary_upcoming[$index]['group_name'] = $fee['fees_name'];
                        }
                        $monthlySummary_upcoming[$index]['children'][] = $fee;
                        $monthlySummary_upcoming[$index]['childrenc'][] = $this->objOfJwt->GenerateFeeItemToken((array) $fee);
                        $monthlySummary_upcoming[$index]['count'] += 1;
                        $monthlySummary_upcoming[$index]['total_due_amount'] += $fee['due_amount'];
                        if (!empty($latedata)&& $fee['due_amount']>0) {
                            $monthlySummary_upcoming[$index]['total_late_fine'] = $fees_helper->checkfine($latedata[0]['fine_type'], $fee['next_due_date'], $branchID);
                        }
                    }
                    if (count($getStudentinformation) > 0 || count($getStudentFeesDetailsData) || count($upcoming_fees) || count($getPaidRecipt)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success",  "data" => $getStudentinformation, "emi_data" => $getStudentFeesDetailsData, "upcoming_payments" => $monthlySummary_upcoming, "Paid_fees" => $getPaidRecipt, 'payment_recipt_data' => $payment_recipt_data, 'receipt_info' => $receipt_info, 'fee_receipt_setting' => $fee_receipt_setting);
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "failed", 'message' => "No Data Found");
                    }
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }

    private function getPaidReceiptWithChildren($branchID, $class, $student_id, $academy_session_id)
    {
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
        return $getPaidRecipt;
    }

    public function collect_payment()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $params   = json_decode($this->getRawRequestBody(), true);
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
                    return;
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
                            $student_token = $this->NotificationModel->getpushNotificationStudentAndNameById($branchID, $student_id, false);
                            if (!empty($student_token)) {
                                $payment_date = date('Y-m-d');
                                $title = "Payment Successful";
                                $message = "Dear Parents,\n\nThis is to inform you that a payment of {$postData['amount']} has been successfully received for {$student_token[0]['full_name']}. The payment was made using {$postData['payment_type']} on {$payment_date}. The receipt number for the transaction is {$payment_reciept['receipt_no']}.\n\nThank you.\n\nSincerely,\n";
                                $message .= $branchName[0]['branch_name'] ? $branchName[0]['branch_name'] : "Principal";
                                if (trim((string) $student_token[0]['device_token']) !== '') {
                                    pushnotificationCommunicationNew($title, $message, $student_token[0]['device_token'], 'NoticeBoard', $branchID);
                                    $notification_data = array(
                                        "student_id" => $student_id,
                                        "fk_branchID" => $branchID,
                                        "type" => 'student',
                                        "message" => $message,
                                        "title" => $title
                                    );
                                    $this->CommonModel->data_insert('notification_table', $notification_data);
                                }
                                $this->load->library('WhatsAppNotificationQueue');
                                $this->whatsappnotificationqueue->dispatch((int) $branchID, 'fees_payment', $title, $message, ['type' => 'student_ids', 'ids' => [(int) $student_id]], ['module' => 'fees_receipt', 'id' => (string) $payment_reciept['receipt_no']], (string) $staffID);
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
                    return;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }
    public function collectFessmasterPayment()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $params   = json_decode($this->getRawRequestBody(), true);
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
                $academy_session_id = $postData['session_id'];
                $this->load->helper('university_usage');
                if (university_fee_student($this->db, (int) $branchID, (int) $student_id)) {
                    http_response_code('409');
                    echo json_encode(array('Status' => "Failed", 'msg' => 'University student finance is live for this student: collect fees in the university fee screens (fee demands and receipts).'));
                    return;
                }
                if (empty($payment_type) || empty($student_id) || empty($academy_session_id)) {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => REQUIRED_FIELD
                    );
                    echo json_encode($arr);
                    return;
                } else {
                    if (!$this->validateSelectedLedgers($postData)) {
                        return;
                    }
                    $due_amount = $postData['main_amount'] - ($postData['amount'] + $postData['emi_discount']);
                    if ($due_amount == 0) {
                        $payment_status = 'paid';
                    } else {
                        $payment_status = 'partially_paid';
                    }
                    $payment_reciept = array(
                        'receipt_no' => '',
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

                    // The same payment can arrive twice (double click on a slow network,
                    // client/proxy retry). Serialize payments per student and, if an
                    // identical one was just saved, return it instead of saving again.
                    $paymentLock = 'fees_master_pay_' . md5($this->db->database . '_' . $branchID . '_' . $student_id);
                    if ((int) ($this->db->query('SELECT GET_LOCK(?, 10) AS l', [$paymentLock])->row()->l ?? 0) !== 1) {
                        http_response_code('409');
                        echo json_encode(array(
                            'Status' => "Failed",
                            'msg' => 'Another payment for this student is in progress, please try again.'
                        ));
                        return;
                    }
                    try {
                        $duplicateReceiptId = $this->FeesCollectionModel->findRecentDuplicateFeesMasterPayment(
                            $branchID,
                            $student_id,
                            $payment_reciept,
                            $fees_data
                        );
                        if ($duplicateReceiptId) {
                            http_response_code('200');
                            echo json_encode(array(
                                'Status' => "Success",
                                "data" => $duplicateReceiptId,
                                'duplicate' => true
                            ));
                            return;
                        }
                        $payment_reciept['receipt_no'] = receiptNumber($branchID);
                        $fees_recipt_id = $this->FeesCollectionModel->collectFessmasterPayment(
                            $student_id,
                            $payment_reciept,
                            $fees_data
                        );
                        if ($fees_recipt_id) {
                            $this->feesaccountingservice->createFeesMasterReceiptVoucher(
                                (int) $branchID,
                                (int) $staffID,
                                (string) $payment_reciept['receipt_date'],
                                (array) $postData,
                                (array) $payment_reciept,
                                (array) $fees_data,
                                (int) $fees_recipt_id
                            );
                        }
                    } finally {
                        $this->db->query('SELECT RELEASE_LOCK(?)', [$paymentLock]);
                    }

                    if ($fees_recipt_id) {
                        $branchName = $this->BranchModel->getBranchDetails($branchID);
                        $student_token = $this->NotificationModel->getpushNotificationStudentAndNameById($branchID, $student_id, false);
                        if (!empty($student_token)) {
                            $payment_date = date('Y-m-d');
                            $title = "Payment Successful";
                            $message = "Dear Parents,\n\nThis is to inform you that a payment of {$postData['amount']} has been successfully received for {$student_token[0]['full_name']}. The payment was made using {$postData['payment_type']} on {$payment_date}. The receipt number for the transaction is {$payment_reciept['receipt_no']}.\n\nThank you.\n\nSincerely,\n";
                            $message .= $branchName[0]['branch_name'] ? $branchName[0]['branch_name'] : "Principal";
                            if (trim((string) $student_token[0]['device_token']) !== '') {
                                pushnotificationCommunicationNew($title, $message, $student_token[0]['device_token'], 'NoticeBoard', $branchID);
                                $notification_data = array(
                                    "student_id" => $student_id,
                                    "fk_branchID" => $branchID,
                                    "type" => 'student',
                                    "message" => $message,
                                    "title" => $title
                                );
                                $this->CommonModel->data_insert('notification_table', $notification_data);
                            }
                            $this->load->library('WhatsAppNotificationQueue');
                            $this->whatsappnotificationqueue->dispatch((int) $branchID, 'fees_payment', $title, $message, ['type' => 'student_ids', 'ids' => [(int) $student_id]], ['module' => 'fees_receipt', 'id' => (string) $payment_reciept['receipt_no']], (string) $staffID);
                        }
                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $fees_recipt_id);
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "failed", 'message' => PLEASE_TRY_AGAIN);
                    }

                    echo json_encode($arr);
                    return;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }
    public function payment_recipt()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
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
                        $total_receipt_amount = 0;
                        foreach ($paymentHistory as $item) {
                            $total_receipt_amount += $item['receipt_amount'];
                        }
                        
                        $receipt_settings = $this->FeesCollectionModel->receipt_settings($branchID);
                        http_response_code('200');
                        $arr = array('Status' => "Success", "paymentInfo" => $payment_recipt_data, 'paymentHistory' => $paymentHistory, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings,'receipt_amount'=>$total_receipt_amount,'due_amount'=>$payment_recipt_data['0']['due_amount']);
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "failed", "data" => []);
                    }
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('400');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }
    public function getReciptDetailsFeesMaster()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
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
                echo json_encode($arr);
                return;
            } else {
                $trsportFees = false;
                if ($payment_recipt_data = $this->FeesCollectionModel->getReciptDetailsFeesMaster($receipt_id, $branchID, $active_session)) {
                    $getFeesTrasportPaid = $this->FeesCollectionModel->getFeesTrasportPaidPrint($branchID, $receipt_id, $active_session);
                    $paymentHistory = $this->FeesCollectionModel->paymentHistoryFeesMaster($receipt_id, $branchID);
                     $total_receipt_amount = 0;
                     $total_due_amount = 0;
                        foreach ($paymentHistory as $item) {
                            $total_receipt_amount += $item['receipt_amount'];
                            $total_due_amount += $item['due_amount'];
                        }
                   
                    if (count($getFeesTrasportPaid) > 0) {
                        foreach ($getFeesTrasportPaid as $transportfess) {
                            array_push($payment_recipt_data, $transportfess);
                        }
                    }
                    http_response_code('200');
                    $arr = array('Status' => "Success", "trsportFees" => $trsportFees,  'paymentHistory' => $paymentHistory,  "paymentInfo" => $payment_recipt_data, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings,'receipt_amount'=>$total_receipt_amount,'due_amount'=>$total_due_amount);
                    echo json_encode($arr);
                    return;
                } else {
                    $getFeesTrasportPaid = $this->FeesCollectionModel->getFeesTrasportPaidPrint($branchID, $receipt_id, $active_session);
                    $paymentHistory = $this->FeesCollectionModel->paymentHistoryFeesMaster($receipt_id, $branchID);
                    $total_receipt_amount = 0;
                    $total_due_amount = 0;
                    foreach ($paymentHistory as $item) {
                        $total_receipt_amount += $item['receipt_amount'];
                        $total_due_amount += $item['due_amount'];
                    }
                    if (count($getFeesTrasportPaid) > 0) {
                        $arr = array('Status' => "Success", "trsportFees" => $trsportFees, 'paymentHistory' => $paymentHistory, "paymentInfo" => $getFeesTrasportPaid, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings,'receipt_amount'=>$total_receipt_amount,'due_amount'=>$total_due_amount);
                    } else {
                        $arr = array('Status' => "failed", "data" => []);
                    }
                    echo json_encode($arr);
                    return;
                }
            }
        } catch (Exception $e) {
             $this->response(401, $e->getMessage());
        }
    }
    public function PartiallyPaidRecipt()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $receipt_id = $this->input->get('receipt_id');
            $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
            $receipt_settings = $this->FeesCollectionModel->receipt_settings($branchID);
            if (empty($receipt_id) || empty($branchID)) {
                http_response_code('500');
                $arr = array(
                    'Status' => "Failed",
                    "msg" => REQUIRED_FIELD
                );
                echo json_encode($arr);
                return;
            } else {
                if ($payment_recipt_data = $this->FeesCollectionModel->PartiallyPaidRecipt($receipt_id, $branchID)) {
                    $arr = array('Status' => "Success", 'paymentHistory' => [], "paymentInfo" => $payment_recipt_data, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings);
                    echo json_encode($arr);
                    return;
                } else {
                    http_response_code('400');
                    echo json_encode(array('Status' => "failed", "data" => []));
                    return;
                }
            }
        } catch (Exception $e) {
             $this->response(401, $e->getMessage());
        }
    }
    public function getReciptDetailsStore()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $receipt_id = $this->input->get('receipt_id');
            if (empty($receipt_id) || empty($branchID)) {
                http_response_code('400');
                $arr = array(
                    'Status' => "Failed",
                    "msg" => REQUIRED_FIELD
                );
            } else {
                if ($payment_recipt_data = $this->FeesCollectionModel->getReciptDetailsStore($receipt_id, $branchID)) {
                   //  $total_receipt_amount = 0;
                    //foreach ($payment_recipt_data as $item) {
                       $total_receipt_amount = $payment_recipt_data[0]['receipt_amount'];
                    //}
                    
                    $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                    $receipt_settings = $this->FeesCollectionModel->receipt_settings($branchID);
                    http_response_code('200');
                    $arr = array('Status' => "Success", "paymentInfo" => $payment_recipt_data, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings,'receipt_amount'=>$total_receipt_amount);
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", "data" => []);
                }
            }
            echo json_encode($arr);
        } catch (Exception $e) {
             $this->response(401, $e->getMessage());
        }
    }
    public function getReciptDetailsLibraryFine()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $receipt_id = $this->input->get('receipt_id');
            if (empty($receipt_id) || empty($branchID)) {
                http_response_code('400');
                $arr = array(
                    'Status' => "Failed",
                    "msg" => REQUIRED_FIELD
                );
            } else {
                if ($payment_recipt_data = $this->FeesCollectionModel->getReciptDetailsLibraryFine($receipt_id, $branchID)) {
                    $total_receipt_amount = 0;
                    foreach ($payment_recipt_data as $item) {
                        $total_receipt_amount += $item['emi_amount'];
                    }

                    $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                    $receipt_settings = $this->FeesCollectionModel->receipt_settings($branchID);
                    http_response_code('200');
                    $arr = array('Status' => "Success", "paymentInfo" => $payment_recipt_data, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings, 'receipt_amount' => $total_receipt_amount);
                } else {
                    http_response_code('404');
                    $arr = array('Status' => "failed", "msg" => "Library fine receipt not found", "data" => []);
                }
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function getaddmissionFees()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $active_session = $jwtData['active_session'];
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
             $this->response(401, $e->getMessage());
        }
    }
    public function PartiallyPaid()
    {
        $this->validateRequest('POST');

        try {
            $jwtData = $this->getJwtData();
            $params   = $this->getJsonBody();
            $postData = $params['arg'];
            $payment_type = $postData['payment_type'];
            $admission_id = $postData['admission_id'];
            $student_id = $postData['student_id'];
            $next_due_date = $postData['next_due_date'];
            $receipt_date = $postData['receipt_date'];
            $recipt_id = $postData['recipt_id'];
            $due_amount = $postData['dueamount'];
            $academy_session_id = $postData['session_id'];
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
                return;
            } else {
                if (!$this->validateSelectedLedgers($postData)) {
                    return;
                }
                if ($due_amount == 0) {
                    $payment_status = 'paid';
                } else {
                    $payment_status = 'partially_paid';
                }

                $payment_reciept = array(
                    'receipt_no' => '',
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
                // Same double-submit guard as collectFessmasterPayment: one payment
                // per student at a time, and an identical one just saved is returned.
                $paymentLock = 'fees_partial_pay_' . md5($this->db->database . '_' . $branchID . '_' . $student_id);
                if ((int) ($this->db->query('SELECT GET_LOCK(?, 10) AS l', [$paymentLock])->row()->l ?? 0) !== 1) {
                    http_response_code('409');
                    echo json_encode(array(
                        'Status' => "Failed",
                        'msg' => 'Another payment for this student is in progress, please try again.'
                    ));
                    return;
                }
                try {
                    $duplicateReceiptId = $this->FeesCollectionModel->findRecentDuplicatePartialPayment(
                        $student_id,
                        $payment_reciept
                    );
                    if ($duplicateReceiptId) {
                        http_response_code('200');
                        echo json_encode(array(
                            'Status' => "Success",
                            "data" => $duplicateReceiptId,
                            'duplicate' => true
                        ));
                        return;
                    }
                    $payment_reciept['receipt_no'] = receiptNumber($branchID);
                    $fees_recipt_id = $this->FeesCollectionModel->PartiallyPaid(
                        $student_id,
                        $payment_reciept,
                        $recipt_id
                    );
                    if ($fees_recipt_id) {
                        $this->createAdmissionDueAccountingVoucher(
                            (int) $branchID,
                            (int) $staffID,
                            (string) $receipt_date,
                            (array) $postData,
                            (array) $payment_reciept,
                            (int) $fees_recipt_id
                        );
                    }
                } finally {
                    $this->db->query('SELECT RELEASE_LOCK(?)', [$paymentLock]);
                }

                if ($fees_recipt_id) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "data" => $fees_recipt_id);
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", 'message' => PLEASE_TRY_AGAIN);
                }

                echo json_encode($arr);
                return;
            }
        } catch (Exception $e) {
             $this->response(401, $e->getMessage());
        }
    }

    /**
     * Checks the Income / Cash-Bank ledgers picked on the collection screen
     * (arg.ledger_id, arg.payment_ledger_id) before any payment is saved.
     * Both are optional - when absent the voucher uses the default ledgers.
     * Sends a 400 and returns false when a given ledger is not valid.
     */
    private function validateSelectedLedgers(array $postData): bool
    {
        $this->load->library('IncomeExpenseAccountingService');
        try {
            $this->incomeexpenseaccountingservice->resolveOptionalLedgers(
                IncomeExpenseAccountingService::TYPE_INCOME,
                $postData['ledger_id'] ?? 0,
                $postData['payment_ledger_id'] ?? 0
            );
        } catch (InvalidArgumentException $e) {
            http_response_code('400');
            echo json_encode(array('Status' => "Failed", 'msg' => $e->getMessage()));
            return false;
        }
        return true;
    }

    private function createAdmissionDueAccountingVoucher(
        int $branchID,
        int $staffId,
        string $receiptDate,
        array $postData,
        array $paymentReceipt,
        int $receiptId
    ): ?int {
        $voucherId = null;

        try {
            $paymentType = trim((string) ($postData['payment_type'] ?? 'Cash'));
            $paymentModeId = $this->Account_model->get_payment_mode_id_by_name($paymentType);

            $cashLedger = $this->Account_model->get_ledger_by_name('Main Cash Account', 'asset');
            if (!$cashLedger) {
                $cashLedger = $this->Account_model->get_ledger_by_name('Cash Account', 'asset');
            }

            $bankLedger = $this->Account_model->get_ledger_by_name('Main Bank Account', 'asset');
            if (!$bankLedger) {
                $bankLedger = $this->Account_model->get_ledger_by_name('State Bank of India', 'asset');
            }

            // Cash basis: the admission voucher only posts the amount received,
            // so a due collection is admission income, not a receivable reduction.
            $admissionFeeLedger = $this->Account_model->get_ledger_by_name('Admission Fee', 'income');

            $cashLedgerId = $cashLedger ? (int) $cashLedger['id'] : 1;
            $bankLedgerId = $bankLedger ? (int) $bankLedger['id'] : 2;
            $admissionFeeLedgerId = $admissionFeeLedger ? (int) $admissionFeeLedger['id'] : 8;

            $isCash = strtolower($paymentType) === 'cash';
            $paymentLedgerId = $isCash ? $cashLedgerId : $bankLedgerId;

            // Ledgers picked on the collection screen (checked by validateSelectedLedgers).
            if ((int) ($postData['ledger_id'] ?? 0) > 0) {
                $admissionFeeLedgerId = (int) $postData['ledger_id'];
            }
            if ((int) ($postData['payment_ledger_id'] ?? 0) > 0) {
                $paymentLedgerId = (int) $postData['payment_ledger_id'];
            }

            $receivedAmount = (float) ($postData['amount'] ?? 0);
            $receivedAmount = round(max(0.0, $receivedAmount), 2);
            if ($receivedAmount <= 0) {
                return null;
            }

            $receiptNo = (string) ($paymentReceipt['receipt_no'] ?? '');
            $admissionId = (int) ($postData['admission_id'] ?? 0);
            $studentId = (int) ($postData['student_id'] ?? 0);

            $narration = 'Admission due collection';
            if ($receiptNo !== '') {
                $narration .= ': ' . $receiptNo;
            }
            if ($admissionId > 0) {
                $narration .= ' - Admission ID: ' . $admissionId;
            }
            if ($studentId > 0) {
                $narration .= ' - Student ID: ' . $studentId;
            }

            $voucherId = $this->accountingservice->createVoucher([
                'voucher_type' => 'Receipt',
                'date' => $receiptDate,
                'branch_id' => $branchID,
                'created_by' => $staffId,
                'reference_module' => 'admission_due',
                'reference_id' => $receiptId,
                'narration' => $narration,
                'payment_mode_id' => $paymentModeId,
                'entries' => [
                    [
                        'ledger_id' => $paymentLedgerId,
                        'amount' => $receivedAmount,
                        'entry_type' => 'Dr',
                        'line_narration' => 'Due received'
                    ],
                    [
                        'ledger_id' => $admissionFeeLedgerId,
                        'amount' => $receivedAmount,
                        'entry_type' => 'Cr',
                        'line_narration' => 'Admission fees income'
                    ]
                ]
            ]);
        } catch (Exception $e) {
            log_message('error', 'Accounting Service Error (Admission Due): ' . $e->getMessage());
        }

        return $voucherId;
    }
    public function PartiallyPaidFeesMaster()
    {
        $this->validateRequest('POST');
        try {

            $jwtData = $this->getJwtData();
            $params   = $this->getJsonBody();
            if (!is_array($params) || !isset($params['arg']) || !is_array($params['arg'])) {
                http_response_code('400');
                echo json_encode(array('Status' => "Failed", 'msg' => 'invalid request body'));
                return;
            }
            $postData = $params['arg'];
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
            $due_amount = isset($postData['dueamount']) ? $postData['dueamount'] : 0;
            $this->load->helper('university_usage');
            if (university_fee_student($this->db, (int) ($jwtData['branchID'] ?? 0), $student_id) || university_fee_receipt($this->db, $recipt_id) || university_fee_receipt($this->db, $parent_recipt_id)) {
                http_response_code('409');
                echo json_encode(array('Status' => "Failed", 'msg' => 'University student finance is live for this student: collect fees in the university fee screens (fee demands and receipts).'));
                return;
            }
     
            $receipt_date = $postData['receipt_date'];

            if ($due_amount < 0) {
                $due_amount = 0.0;
            }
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
                return;
            }
            if ($payment_type === '' || $recipt_id <= 0 || $student_id <= 0 || $academy_session_id <= 0) {
                http_response_code('400');
                $arr = array(
                    'Status' => "Failed",
                    "msg" => REQUIRED_FIELD
                );
                echo json_encode($arr);
                return;
            } else {
                if (!$this->validateSelectedLedgers($postData)) {
                    return;
                }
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
                        return;
                    }
                }
                $payment_reciept = array(
                    'receipt_no' => '',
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


                // Same double-submit guard as collectFessmasterPayment: one payment
                // per student at a time, and an identical one just saved is returned.
                $paymentLock = 'fees_master_due_pay_' . md5($this->db->database . '_' . $branchID . '_' . $student_id);
                if ((int) ($this->db->query('SELECT GET_LOCK(?, 10) AS l', [$paymentLock])->row()->l ?? 0) !== 1) {
                    http_response_code('409');
                    echo json_encode(array(
                        'Status' => "Failed",
                        'msg' => 'Another payment for this student is in progress, please try again.'
                    ));
                    return;
                }
                try {
                    $duplicateReceiptId = $this->FeesCollectionModel->findRecentDuplicateFeesMasterDuePayment(
                        $student_id,
                        $payment_reciept
                    );
                    if ($duplicateReceiptId) {
                        http_response_code('200');
                        echo json_encode(array(
                            'Status' => "Success",
                            "data" => $duplicateReceiptId,
                            'duplicate' => true
                        ));
                        return;
                    }
                    $payment_reciept['receipt_no'] = receiptNumber($branchID);
                    $fees_recipt_id = $this->FeesCollectionModel->PartiallyPaidFeesMaster(
                        $student_id,
                        $payment_reciept,
                        $parent_recipt_id
                    );
                    if ($fees_recipt_id) {
                        //  Fees partially collection
                        $this->createFeesMasterDueAccountingVoucher(
                            (int) $branchID,
                            (int) $staffID,
                            (string) $receipt_date,
                            (array) $postData,
                            (array) $payment_reciept,
                            (int) $fees_recipt_id
                        );
                    }
                } finally {
                    $this->db->query('SELECT RELEASE_LOCK(?)', [$paymentLock]);
                }

                if ($fees_recipt_id) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "data" => $fees_recipt_id);
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", 'message' => '!ohh someting went Wrong please try Again');
                }

                echo json_encode($arr);
                return;
            }
        } catch (Exception $e) {
             $this->response(401, $e->getMessage());
        }
    }

    private function createFeesMasterDueAccountingVoucher(
        int $branchId,
        int $staffId,
        string $receiptDate,
        array $postData,
        array $paymentReceipt,
        int $receiptId
    ): ?int {
        $voucherId = null;

        try {
            $paymentType = trim((string) ($postData['payment_type'] ?? 'Cash'));
            $paymentModeId = $this->Account_model->get_payment_mode_id_by_name($paymentType);

            $cashLedger = $this->Account_model->get_ledger_by_name('Main Cash Account', 'asset');
            if (!$cashLedger) {
                $cashLedger = $this->Account_model->get_ledger_by_name('Cash Account', 'asset');
            }

            $bankLedger = $this->Account_model->get_ledger_by_name('Main Bank Account', 'asset');
            if (!$bankLedger) {
                $bankLedger = $this->Account_model->get_ledger_by_name('State Bank of India', 'asset');
            }

            // Cash basis: the fees master voucher only posts the amount received,
            // so a due collection is fee income, not a receivable reduction.
            $tuitionFeeLedger = $this->Account_model->get_ledger_by_name('Tuition Fee', 'income');
            if (!$tuitionFeeLedger) {
                $tuitionFeeLedger = $this->Account_model->get_ledger_by_name('Default Sales/Fee Ledger', 'income');
            }

            $cashLedgerId = $cashLedger ? (int) $cashLedger['id'] : 1;
            $bankLedgerId = $bankLedger ? (int) $bankLedger['id'] : 2;
            $tuitionFeeLedgerId = $tuitionFeeLedger ? (int) $tuitionFeeLedger['id'] : 9;

            $isCash = strtolower($paymentType) === 'cash';
            $paymentLedgerId = $isCash ? $cashLedgerId : $bankLedgerId;

            // Ledgers picked on the collection screen (checked by validateSelectedLedgers).
            if ((int) ($postData['ledger_id'] ?? 0) > 0) {
                $tuitionFeeLedgerId = (int) $postData['ledger_id'];
            }
            if ((int) ($postData['payment_ledger_id'] ?? 0) > 0) {
                $paymentLedgerId = (int) $postData['payment_ledger_id'];
            }

            $receivedAmount = (float) ($postData['amount'] ?? 0);
            $receivedAmount = round(max(0.0, $receivedAmount), 2);
            if ($receivedAmount <= 0) {
                return null;
            }

            $receiptNo = (string) ($paymentReceipt['receipt_no'] ?? '');
            $studentId = (int) ($postData['student_id'] ?? 0);
            $parentReceiptId = (int) ($postData['parent_recipt_id'] ?? 0);

            $narration = 'Fees master due collection';
            if ($receiptNo !== '') {
                $narration .= ': ' . $receiptNo;
            }
            if ($studentId > 0) {
                $narration .= ' - Student ID: ' . $studentId;
            }
            if ($parentReceiptId > 0) {
                $narration .= ' - Parent Receipt ID: ' . $parentReceiptId;
            }

            $voucherId = $this->accountingservice->createVoucher([
                'voucher_type' => 'Receipt',
                'date' => $receiptDate,
                'branch_id' => $branchId,
                'created_by' => $staffId,
                'reference_module' => 'fees_master_due',
                'reference_id' => $receiptId,
                'narration' => $narration,
                'payment_mode_id' => $paymentModeId,
                'entries' => [
                    [
                        'ledger_id' => $paymentLedgerId,
                        'amount' => $receivedAmount,
                        'entry_type' => 'Dr',
                        'line_narration' => 'Due received'
                    ],
                    [
                        'ledger_id' => $tuitionFeeLedgerId,
                        'amount' => $receivedAmount,
                        'entry_type' => 'Cr',
                        'line_narration' => 'Fees income'
                    ]
                ]
            ]);
        } catch (Exception $e) {
            log_message('error', 'Accounting Service Error (Fees Master Due): ' . $e->getMessage());
        }

        return $voucherId;
    }

    public function getStudenttranstionlog()
    {

        $this->validateRequest('GET');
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
                return;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        
    }
    public function branchHeader()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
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
                return;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }

    public function addFine()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
                if ($auth === '') {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => INVALID_TOKEN));
                    return;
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
                    return;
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
                return;
            }
        }
    }

    public function editFine()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
                if ($auth === '') {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => "Authorization header missing"));
                    return;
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
                    return;
                }

                $fine_id_raw = $this->input->post('fine_id');
                $fine_id = is_numeric($fine_id_raw) ? intval($fine_id_raw) : 0;
                if ($fine_id <= 0) {
                    http_response_code('400');
                    echo json_encode(array('Status' => 'failed', 'message' => REQUIRED_FIELD));
                    return;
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
                    return;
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
                return;
            }
        }
    }

    public function    getfineDetailsById()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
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
                    return;
                }
                $where = array('id' => $fine_id, 'fk_branchID' => $branchID);
                $fine_details = $this->CommonModel->fetch_all_table_new('manage_fine', $where);
                if (empty($fine_details)) {
                    http_response_code('400');
                    echo json_encode(array('Status' => 'failed', 'message' => PLEASE_TRY_AGAIN));
                    return;
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "data" => $fine_details);
                    echo json_encode($arr);
                    return;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }


    public function getfineList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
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
                return;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }
    public function deleteFine(int $fine_id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $isSchool = ($jwtData['role'] == 'school');
                $branchID = $isSchool ? $jwtData['ID'] : $jwtData['branchID'];
                if (empty($fine_id)) {
                    http_response_code('400');
                    echo json_encode(array('Status' => 'failed', 'message' => 'Fine ID is required'));
                    return;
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
                return;
            }
        }
    }

    public function editEmiReceipt()
    {
        $this->validateRequest('POST');
        try {
            $this->getJwtData();
            $payload = $this->getJsonBody();
            if ($payload === array()) {
                $payload = (array) $params = $this->getJsonBody();
            }
            if (empty($payload['admission_id'] || $payload['receipt_amount'])) {
                http_response_code('400');
                echo json_encode(array('Status' => 'failed', 'message' => 'Admission ID or Receipt Amount is required'));
                return;
            } else {

                $this->FeesCollectionModel->editEmiReceipt($payload);
                http_response_code('200');
                $arr = array('Status' => "Success", 'message' => 'Emi Receipt Updated Successfully');
                echo json_encode($arr);
                return;
            }
        } catch (Exception $e) {
             $this->response(401, $e->getMessage());
        }
    }

    public function editPreviousDue()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $staffID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                $branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
                $role_type = 'Branch_manager';
            } else {
                $staffID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                $branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
                $role_type = 'Employee';
            }
            $academy_session_id = $jwtData['active_session'];

            $payload = $this->getJsonBody();
            if ($payload === array()) {
                $payload = (array) $params = $this->getJsonBody();
            }
            if (empty($payload['student_id'] || empty($payload['previous_title']) || empty($payload['previous_due']) || $payload['previous_due'] == 0)) {
                http_response_code('400');
                echo json_encode(array('Status' => 'failed', 'message' => 'Student ID or Previous Due is required'));
                return;
            } else {

                if ($this->FeesCollectionModel->editPreviousDue($payload, $branchID, $academy_session_id, receiptNumber($branchID), $role_type, $staffID)) {
                    $this->response('200', 'Previous Due Updated Successfully');
                } else {
                    $this->response('400', 'Previous Due Updated Failed');
                }
            }
        } catch (Exception $e) {
             $this->response(401, $e->getMessage());
        }
    }
    public function deleteFeesReceipt()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method !== 'POST' && $method !== 'DELETE') {
            $this->response(400, BAD_REQUEST);
        }
        try {
            $jwtData = $this->getJwtData();
            $staffID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
            $branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
            if ($branchID <= 0) {
                $this->response(400, INVALID_BRANCH_ID);
            }

            $payload = $this->getJsonBody();
            if (isset($payload['arg']) && is_array($payload['arg'])) {
                $payload = $payload['arg'];
            }
            $receipt_raw = $payload['receipt_id'] ?? 0;
            $receipt_id = is_numeric($receipt_raw) ? intval($receipt_raw) : 0;
            if ($receipt_id <= 0) {
                $this->response(400, 'Receipt ID is required');
            }
            $this->load->helper('university_usage');
            if (university_fee_receipt($this->db, $receipt_id)) {
                $this->response(409, 'This receipt was made by university student finance: change or cancel it in the university fee screens.');
                return;
            }
            $userType = (($jwtData['role'] ?? '') === 'school') ? 'admin' : 'staff';
            $oldReceipt = $this->CommonModel->fetch_all_table_new('fee_receipt', array('id' => $receipt_id, 'fk_branchID' => $branchID));

            $result = $this->FeesCollectionModel->deleteFeesMasterReceipt(
                $receipt_id,
                $branchID,
                $staffID,
                (string) $this->input->ip_address()
            );
            if (is_array($result)) {
                $this->activitylog->save([
                    'user_id'     => $staffID,
                    'user_type'   => $userType,
                    'module'      => 'Fees',
                    'action_type' => 'DELETE',
                    'record_id'   => $receipt_id,
                    'old_data'    => !empty($oldReceipt) ? $oldReceipt[0] : [],
                    'new_data'    => [],
                    'remarks'     => 'Fees Receipt Deleted Successfully'
                ]);
                $this->response(200, 'Fees Receipt Deleted Successfully', $result);
            }
            $this->response(400, (string) $result);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function editFeesReceipt()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $staffID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
            $branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
            if ($branchID <= 0) {
                $this->response(400, INVALID_BRANCH_ID);
            }

            $payload = $this->getJsonBody();
            if (isset($payload['arg']) && is_array($payload['arg'])) {
                $payload = $payload['arg'];
            }
            $receipt_raw = $payload['receipt_id'] ?? 0;
            if (!is_numeric($receipt_raw) || intval($receipt_raw) <= 0) {
                $this->response(400, 'Receipt ID is required');
            }
            $this->load->helper('university_usage');
            if (university_fee_receipt($this->db, intval($receipt_raw))) {
                $this->response(409, 'This receipt was made by university student finance: change or cancel it in the university fee screens.');
                return;
            }
            if (!isset($payload['receipt_amount']) || !is_numeric($payload['receipt_amount'])) {
                $this->response(400, 'Receipt Amount is required');
            }

            $result = $this->FeesCollectionModel->editFeesReceipt(
                $payload,
                $branchID,
                $staffID,
                (string) ($_SERVER['REMOTE_ADDR'] ?? '')
            );
            if (!is_array($result)) {
                $this->response(400, (string) $result);
            }

            $this->activitylog->save([
                'user_id'     => $staffID,
                'user_type'   => (($jwtData['role'] ?? '') === 'school') ? 'admin' : 'staff',
                'module'      => 'Fees',
                'action_type' => 'UPDATE',
                'record_id'   => intval($receipt_raw),
                'old_data'    => $result['old'],
                'new_data'    => $result['new'],
                'remarks'     => 'Fees Receipt Updated Successfully'
            ]);
            $this->response(200, 'Fees Receipt Updated Successfully', [
                'receipt'        => $result['new'],
                'due_amount'     => $result['due_amount'],
                'voucher_synced' => $result['voucher_synced'],
                'merged_receipts' => $result['merged_receipts'],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
