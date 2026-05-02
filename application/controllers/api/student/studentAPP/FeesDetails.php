<?php
require_once APPPATH . '/libraries/CreatorJwt.php';
class FeesDetails extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('FeesCollectionModel');
        $this->load->model('CommonModel');
        $this->load->helper('main_helper');
        $this->load->helper('fees_helper');
    }

    public function index()
    {
        $fees_helper = new Feeshelper();
        $todayDate =  Date("Y-m-d");
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);

                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }


                $latedata = $this->CommonModel->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
                $student_id = $jwtData['ID'];
                $searchDate = $params['search_date'];
                $class = $params['class_id'];
                $academy_session_id = $params['session_id'];
                if (empty($academy_session_id) || empty($student_id) || empty($searchDate) || empty($class) || $class == 0) {
                    $arr = array('Status' => "Success", "msg" =>PLEASE_TRY_AGAIN);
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
                    $getStudentFeesDetailsData = $this->FeesCollectionModel->getStudentFeesDetails($branchID, $student_id);
                    $payment_recipt_data = $this->FeesCollectionModel->getReciptDetailsAdmissionDetails($student_id, $branchID,$academy_session_id);
                    $getStudentFeesDetails = array();
                    foreach ($getStudentFeesDetailsData as $emidata) {
                        if ($emidata['status'] == 'due') {
                            if ($todayDate > $emidata['emi_date']) {
                                $datetime1 = new DateTime($todayDate);
                                $datetime2 = new DateTime($emidata['emi_date']);

                                $difference = $datetime1->diff($datetime2);
                                $nodays = $difference->days;
                                if ($latedata > 0) {
                                    $fine_amount = $latedata[0]['fine_amount'];
                                    $emidata['late_fine'] = $nodays * $fine_amount;
                                }
                            } else {

                                $emidata['late_fine'] = 0;
                            }
                        } else {
                            $emidata['late_fine'] = 0;
                        }
                        array_push($getStudentFeesDetails, $emidata);
                    }
                    $getStudentinformation = $this->FeesCollectionModel->getStudentinformation($branchID, $student_id);
                    $getPaidRecipt = $this->FeesCollectionModel->getFeesMasterPaidGroup($branchID, $student_id, $academy_session_id);

                    foreach ($getPaidRecipt as $key => $receipt) {
                        $get_paid = $this->FeesCollectionModel->getFeesMasterPaid($branchID, $class, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
                        $getFeesTrasportPaid = $this->FeesCollectionModel->getFeesTrasportPaid($branchID, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
                        $getPaidRecipt[$key]["children"] = $get_paid;
                        if (count($getFeesTrasportPaid) > 0) {
                            foreach ($getFeesTrasportPaid as $transportfess) {
                                array_push($getPaidRecipt[$key]["children"], $transportfess);
                            }
                        }
                    }
                    usort($upcoming_fees, function ($a, $b) {
                        return new DateTime($a['next_due_date']) <=> new DateTime($b['next_due_date']);
                    });
                    if (count($getStudentinformation) > 0 || count($getStudentFeesDetails) || count($upcoming_fees) || count($getPaidRecipt)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success",  "data" => $getStudentinformation, "emi_data" => $getStudentFeesDetails, "upcoming_payments" => $upcoming_fees, "Paid_fees" => $getPaidRecipt, 'payment_recipt_data' => $payment_recipt_data);
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "failed", 'message' => NO_DATA_FOUND);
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
    public function payOnlineShortByMonths()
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
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);

                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $latedata = $this->CommonModel->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
                $receipt_settings = $this->FeesCollectionModel->receipt_settings($branchID);
                $student_id = $jwtData['ID'];
                $searchDate = $params['search_date'];
                $class = $params['class_id'];
                $academy_session_id = $params['session_id'];
                if (empty($academy_session_id) || empty($student_id) || empty($searchDate) || empty($class) || $class == 0) {
                    $arr = array('Status' => "Success", "msg" => PLEASE_TRY_AGAIN);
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
                        $previois_fees = $receipt_settings[0]['previois_fees'];
                        if($previois_fees == 1)
                        {
                            $previousFeesArray= [];
                            if($student_history= $this->FeesCollectionModel->student_history($student_id,$academy_session_id))
                            {
                                foreach($student_history as $key=>$previous_session)
                                {
                                    $previous_due = $fees_helper->getStudentStudentPaidUpcomingFees($student_id, $previous_session['class_id'], $branchID, $previous_session['start_date'], $previous_session['end_date'], $previous_session['session_id']);
                                    if(count($previous_due)>0)
                                    {
                                        foreach($previous_due as $key=>$pre_val)
                                        {
                                            array_push($previousFeesArray,$pre_val);
                                        }
                                    }
                                    
                                }
                            }
                        foreach($previousFeesArray as $key =>$previous_fees_due)
                        {
                                array_push($upcoming_fees, $previous_fees_due);
                        }
                    }
                    /*-----------------------CALCULATION FOR PREVIOUS DUES END HERE-------------------------------------------------*/
                    $getStudentFeesDetails = $this->FeesCollectionModel->getStudentFeesDetails($branchID, $student_id);
                    $payment_recipt_data = $this->FeesCollectionModel->getReciptDetailsAdmissionDetails($student_id, $branchID,$academy_session_id);
                    $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                    $getStudentinformation = $this->FeesCollectionModel->getStudentinformation($branchID, $student_id);
                    $getPaidRecipt = $this->FeesCollectionModel->getFeesMasterPaidGroup($branchID, $student_id, $academy_session_id);
                    foreach ($getPaidRecipt as $key => $receipt) {
                        $get_paid = $this->FeesCollectionModel->getFeesMasterPaid($branchID, $class, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
                        $getFeesTrasportPaid = $this->FeesCollectionModel->getFeesTrasportPaid($branchID, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
                        $payment_paid = $this->FeesCollectionModel->paymentHistoryFeesMasterSum($receipt['fees_receipt_id'],$branchID);
                        $total_paid=$payment_paid->total_paid;
                        $getPaidRecipt[$key]["total_paid_amount"] = $total_paid;
                        if(!empty($get_paid))
                        {
                            $getPaidRecipt[$key]["children"] = $get_paid;
                        }
                        if (count($getFeesTrasportPaid) > 0 && !empty($get_paid)) {
                            foreach ($getFeesTrasportPaid as $transportfess) {
                                array_push($getPaidRecipt[$key]["children"], $transportfess);
                            }
                        }
                        if (count($getFeesTrasportPaid) >0) {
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
                            $monthMap[$monthKey] = count($monthlySummary_upcoming); // index in summary arra
                            $monthlySummary_upcoming[] = [
                                'titel'=>'',
                                'group_name'=>'',
                                'id'=>strtotime($monthKey),
                                'next_due_date' => $monthKey,
                                'count' => 0,
                                'total_due_amount' => 0.0,
                                'due_amount' => 0,
                                'total_late_fine' => 0,
                                'late_fine' => 0,
                                'children' => [],
                                'childrenEnc' => []
                            ];
                        }
                        $index = $monthMap[$monthKey];
                        @$monthlySummary_upcoming[$index]['group_name'] .=  $fee['fees_name'].'-'.$fee['group_name'] . ', ';
                        $monthlySummary_upcoming[$index]['children'][] = $fee;
                        $monthlySummary_upcoming[$index]['childrenc'][] = $this->objOfJwt->GenerateToken($fee);
                        $monthlySummary_upcoming[$index]['count'] += 1;
                        $monthlySummary_upcoming[$index]['total_due_amount'] += $fee['due_amount'];
                        $monthlySummary_upcoming[$index]['total_late_fine']= $fees_helper->checkfine($latedata[0]['fine_type'], $fee['next_due_date'],$branchID);
                    }
                    if (count($getStudentinformation) > 0 || count($getStudentFeesDetails) || count($upcoming_fees) || count($getPaidRecipt)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success",  "data" => $getStudentinformation, "emi_data" => $getStudentFeesDetails, "upcoming_payments" => $monthlySummary_upcoming, "Paid_fees" => $getPaidRecipt, 'payment_recipt_data' => $payment_recipt_data,'receipt_info'=>$receipt_info,'receipt_settings'=>$receipt_settings);
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Success",  "data" => $getStudentinformation, "emi_data" => [], "upcoming_payments" => [], "Paid_fees" => [], 'payment_recipt_data' => [],'receipt_info'=>[],'receipt_settings'=>$receipt_settings);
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
    public function payment_recipt()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $active_session = $jwtData['active_session'];
                $admission_id = $this->input->get('admission_id');
                if (empty($admission_id) || empty($branchID)) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => PLEASE_TRY_AGAIN
                    );
                } else {
                    if ($payment_recipt_data = $this->FeesCollectionModel->getReciptDetails($admission_id,$active_session)) {
                        $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                        $paymentHistory = $this->FeesCollectionModel->paymentHistory($admission_id,$branchID);
                        $receipt_settings = $this->FeesCollectionModel->receipt_settings($branchID);
                        http_response_code('200');
                        $arr = array('Status' => "Success", "paymentInfo" => $payment_recipt_data ,'paymentHistory'=>$paymentHistory, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings);
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "failed", "data" => []);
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
    public function getReciptDetailsFeesMaster()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['branchID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                 $active_session = $jwtData['active_session'];
                $student_id=$jwtData['ID'];
                $receipt_id = $this->input->get('receipt_id');
                $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                $receipt_settings = $this->FeesCollectionModel->receipt_settings($branchID);
                $this->FeesCollectionModel->getStudentinformation($branchID, $student_id);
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
                        $paymentHistory = $this->FeesCollectionModel->paymentHistoryFeesMaster($receipt_id,$branchID);
                        if (count($getFeesTrasportPaid) > 0) {
                            foreach ($getFeesTrasportPaid as $transportfess) {
                                array_push($payment_recipt_data, $transportfess);
                            }
                        }
                        http_response_code('200');
                        $arr = array('Status' => "Success", "trsportFees" => $trsportFees,  'paymentHistory'=>$paymentHistory,  "paymentInfo" => $payment_recipt_data, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings);
                        echo json_encode($arr);
                        exit;
                    } else {
                        $getFeesTrasportPaid = $this->FeesCollectionModel->getFeesTrasportPaidPrint($branchID, $receipt_id, $active_session);
                        $paymentHistory = $this->FeesCollectionModel->paymentHistoryFeesMaster($receipt_id,$branchID);
                        if (count($getFeesTrasportPaid) > 0) {
                            $arr = array('Status' => "Success", "trsportFees" => $trsportFees, 'paymentHistory'=>$paymentHistory, "paymentInfo" => $getFeesTrasportPaid, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings);
                            
                        }else{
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
}

