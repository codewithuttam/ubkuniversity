<?php 
    require APPPATH . '/libraries/CreatorJwt.php';
    class PayOnline extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('FeesCollection_model');
            $this->load->model('Student_model');
            $this->load->model('Common_model');
            $this->load->model('GeneralSetting_model');
            $this->load->model('Branch_model');
            $this->load->model('Notification_model');
            $this->load->helper('main_helper');
            $this->load->helper('fees_helper');
            $this->load->helper('notification_helper');

        }
       public function index()
       {
        //echo 11111; exit;
           $fees_helper = new Fees_helper();
           $todayDate =  Date("Y-m-d");
           $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                exit;
            } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            //print_r($params);exit;
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $branchID = $jwtData['branchID'];
                $latedata = $this->Common_model->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
                $settings = $this->Common_model->fetch_all_table_new('settings', array('fk_branchId' => $branchID));
                $student_id = $jwtData['ID'];
                $searchDate = date('Y-m-d');
                $getStudentinformation = $this->FeesCollection_model->getStudentinformation($branchID,$student_id);
                $class = $getStudentinformation[0]['class_id'];
                $academy_session_id = $params['session_id'];
                if (empty($academy_session_id) || empty($student_id) || empty($searchDate) || empty($class) || $class == 0) {
                    $arr = array('Status' => "Success", "msg" => REQUIRED_FIELD);
                } else {
                    $session_details = $this->Common_model->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
                    $session_end = $session_details[0]['end_date'];
                    $upcoming_fees = $fees_helper->getStudentStudentPaidUpcomingFees($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id);
                    $upcoming_feescount = count($upcoming_fees);
                    if ($this->FeesCollection_model->searchStudentTransportfees($branchID, $student_id)) {
                        $trasport_fees = $fees_helper->getTransportFeesDue($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id, $upcoming_feescount);
                        foreach ($trasport_fees as $trasportFees) {
                            array_push($upcoming_fees, $trasportFees);
                        }
                    }
                    $getStudentFeesDetailsData = $this->FeesCollection_model->getStudentFeesDetails($branchID, $student_id);
                    $payment_recipt_data = $this->FeesCollection_model->getReciptDetailsAdmissionDetails($student_id, $branchID,$academy_session_id);
                    $receipt_info = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                    $getStudentFeesDetails = array();
                    foreach ($getStudentFeesDetailsData as $emi_key => $emidata) {
                        if ($emidata['status'] == 'due') {
                            if ($todayDate > $emidata['emi_date']) {
                                $datetime1 = new DateTime($todayDate);
                                $datetime2 = new DateTime($emidata['emi_date']);

                                $difference = $datetime1->diff($datetime2);
                                $nodays = $difference->days;
                                if ($latedata > 0) {
                                    $late_fine = $latedata[0]['fine_type'];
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
                    
                    $getPaidRecipt = $this->FeesCollection_model->getFeesMasterPaidGroup($branchID, $student_id, $academy_session_id);

                    foreach ($getPaidRecipt as $key => $receipt) {
                        $get_paid = $this->FeesCollection_model->getFeesMasterPaid($branchID, $class, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
                        $getFeesTrasportPaid = $this->FeesCollection_model->getFeesTrasportPaid($branchID, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
                        $getPaidRecipt[$key]["children"] = $get_paid;
                        if (count($getFeesTrasportPaid) > 0) {
                            $traportFess = true;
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
                        $arr = array('Status' => "Success",  "data" => $getStudentinformation, "emi_data" => $getStudentFeesDetails, "upcoming_payments" => $upcoming_fees, "Paid_fees" => $getPaidRecipt, 'payment_recipt_data' => $payment_recipt_data,'receipt_info'=>$receipt_info,'settings'=>$settings );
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
       public function payOnlineShortByMonths()
       {
           $fees_helper = new Fees_helper();
           $todayDate =  Date("Y-m-d");
           $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                exit;
            } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            //print_r($params);exit;
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $branchID = $jwtData['branchID'];
                $latedata = $this->Common_model->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
                $settings = $this->Common_model->fetch_all_table_new('settings', array('fk_branchId' => $branchID));
                $student_id = $jwtData['ID'];
                $searchDate = date('Y-m-d');
                $getStudentinformation = $this->FeesCollection_model->getStudentinformation($branchID,$student_id);
                $class = $getStudentinformation[0]['class_id'];
                $academy_session_id = $params['session_id'];
                if (empty($academy_session_id) || empty($student_id) || empty($searchDate) || empty($class) || $class == 0) {
                    $arr = array('Status' => "Success", "msg" => REQUIRED_FIELD);
                } else {
                        $session_details = $this->Common_model->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
                    $session_end = $session_details[0]['end_date'];
                    //echo $session_end; exit;
                    //echo count($previousFeesArray);exit;
                    $upcoming_fees = $fees_helper->getStudentStudentPaidUpcomingFees($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id);
                    $upcoming_feescount = count($upcoming_fees);
                    if ($this->FeesCollection_model->searchStudentTransportfees($branchID, $student_id)) {
                    //    echo 22222; exit;
                        $trasport_fees = $fees_helper->getTransportFeesDue($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id, $upcoming_feescount);
                        //print_r($trasport_fees);exit;
                        foreach ($trasport_fees as $trasportFees) {
                            array_push($upcoming_fees, $trasportFees);
                        }
                    }
                   
                    /*-----------------------CALCULATION FOR PREVIOUS DUES START HERE-------------------------------------------------*/
                    /*
                    $previousFeesArray= Array();
                    if($student_history= $this->FeesCollection_model->student_history($student_id,$academy_session_id))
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
                    */
                    /*-----------------------CALCULATION FOR PREVIOUS DUES END HERE-------------------------------------------------*/
                    $getStudentFeesDetailsData = $this->FeesCollection_model->getStudentFeesDetails($branchID, $student_id);
                    $payment_recipt_data = $this->FeesCollection_model->getReciptDetailsAdmissionDetails($student_id, $branchID,$academy_session_id);
                    $receipt_info = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                    $getStudentFeesDetails = array();
                    foreach ($getStudentFeesDetailsData as $emi_key => $emidata) {
                        //print_r($emidata);
                        if ($emidata['status'] == 'due') {
                            if ($todayDate > $emidata['emi_date']) {
                                $datetime1 = new DateTime($todayDate);
                                $datetime2 = new DateTime($emidata['emi_date']);

                                $difference = $datetime1->diff($datetime2);
                                $nodays = $difference->days;
                                if ($latedata > 0) {
                                    $late_fine = $latedata[0]['fine_type'];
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
                    $getStudentinformation = $this->FeesCollection_model->getStudentinformation($branchID, $student_id);
                    $getPaidRecipt = $this->FeesCollection_model->getFeesMasterPaidGroup($branchID, $student_id, $academy_session_id);    
                    foreach ($getPaidRecipt as $key => $receipt) {
                        $get_paid = $this->FeesCollection_model->getFeesMasterPaid($branchID, $class, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
                        $getFeesTrasportPaid = $this->FeesCollection_model->getFeesTrasportPaid($branchID, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
                        $payment_paid = $this->FeesCollection_model->paymentHistoryFeesMasterSum($receipt['fees_receipt_id'],$branchID);
                        $total_paid=$payment_paid->total_paid;
                        $getPaidRecipt[$key]["total_paid_amount"] = $total_paid;
                        if(count($get_paid)>0)    
                        {
                            $getPaidRecipt[$key]["children"] = $get_paid;    
                        }
                        if (count($getFeesTrasportPaid) > 0 && count($get_paid)>0) {
                            $traportFess = true;
                            foreach ($getFeesTrasportPaid as $transportfess) {
                                array_push($getPaidRecipt[$key]["children"], $transportfess);
                            }
                        }
                        if (count($getFeesTrasportPaid) >0) {
                            $traportFess = true;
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
                                'children' => []
                            ];
                        }
                        $index = $monthMap[$monthKey];
                        @$monthlySummary_upcoming[$index]['group_name'] .=  $fee['fees_name'].'-'.$fee['group_name'] . ', ';
                        $monthlySummary_upcoming[$index]['children'][] = $fee;
                        $monthlySummary_upcoming[$index]['count'] += 1;
                        $monthlySummary_upcoming[$index]['total_due_amount'] += $fee['due_amount'];
                        $monthlySummary_upcoming[$index]['total_late_fine'] =  $fees_helper->checkfine($latedata[0]['fine_type'], $fee['next_due_date'],$branchID);
                    }

                
                    if (count($getStudentinformation) > 0 || count($getStudentFeesDetails) || count($upcoming_fees) || count($getPaidRecipt)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success",  "data" => $getStudentinformation, "emi_data" => $getStudentFeesDetails, "upcoming_payments" => $monthlySummary_upcoming, "Paid_fees" => $getPaidRecipt, 'payment_recipt_data' => $payment_recipt_data,'receipt_info'=>$receipt_info);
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

       /*---------------APP Fees short BY MONTH------------------------------*/
       public function payOnlineShortByMonths____()
       {
          $fees_helper = new Fees_helper();
        $todayDate =  Date("Y-m-d");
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
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                //print_r($jwtData);exit;
                $latedata = $this->Common_model->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
                $student_id = $params['student_id'];
                $searchDate = $params['search_date'];
                $class = $params['class_id'];
                $academy_session_id = $params['session_id'];


                if (empty($academy_session_id) || empty($student_id) || empty($searchDate) || empty($class) || $class == 0) {
                    $arr = array('Status' => "Success", "msg" => REQUIRED_FIELD);
                    //exit;
                } else {
                    
                }
                echo json_encode($arr);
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
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $receipt_id = $this->input->get('receipt_id');
                $receipt_info = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                $receipt_settings = $this->FeesCollection_model->receipt_settings($branchID);
                if (empty($receipt_id) || empty($branchID)) {
                    http_response_code('500');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => REQUIRED_FIELD
                    );
                } else {
                    $trsportFees = false;
                    if ($payment_recipt_data = $this->FeesCollection_model->getReciptDetailsFeesMaster($receipt_id, $branchID)) {
                        $getFeesTrasportPaid = $this->FeesCollection_model->getFeesTrasportPaidPrint($branchID, $receipt_id);
                        $paymentHistory = $this->FeesCollection_model->paymentHistoryFeesMaster($receipt_id,$branchID);

                        //$trsportFees = false;
                        if (count($getFeesTrasportPaid) > 0) {
                            //$trsportFees = true;
                            foreach ($getFeesTrasportPaid as $transportfess) {
                                array_push($payment_recipt_data, $transportfess);
                            }
                        }
                        http_response_code('200');
                        $arr = array('Status' => "Success", "trsportFees" => $trsportFees,  'paymentHistory'=>$paymentHistory,  "paymentInfo" => $payment_recipt_data, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings);
                        echo json_encode($arr);
                        exit;
                    } else {
                        $getFeesTrasportPaid = $this->FeesCollection_model->getFeesTrasportPaidPrint($branchID, $receipt_id);
                        $paymentHistory = $this->FeesCollection_model->paymentHistoryFeesMaster($receipt_id,$branchID);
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

    // public function collectFessmasterPayment()
    // {
    //     $method = $this->input->server('REQUEST_METHOD');
    //     if ($method != 'POST') {
    //         echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
    //         exit;
    //     } else {
    //         $postData   = json_decode(file_get_contents('php://input'), true);
    //         //print_r($postData);    exit;
    //         //$postData = $params['arg'];
    //         $TxnId = $postData['sabpaisaTxnId'];
    //         $TxnId = $postData['sabpaisaTxnId'];
    //         $header = $this->input->request_headers();
    //         try {
    //             $fees_data = $postData['data'];
    //             $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
    //             $branchID = $jwtData['branchID'];
    //             $student_id = $jwtData['ID'];
    //             $payment_type = 'online';
    //             $academy_session_id = $postData['session_id'];;
    //             if ((empty($payment_type) || empty($student_id) || empty($academy_session_id) || $postData['amount']==0)) {
    //                 http_response_code('400');
    //                 $arr = array(
    //                     'Status' => "Failed",
    //                     "msg" => REQUIRED_FIELD
    //                 );
    //                 echo json_encode($arr);
    //                 exit;
    //             } else {
    //                 $payment_reciept = array(
    //                     'receipt_no' => receiptNumber($branchID),
    //                     'Fees_info' => 'fess master payment',
    //                     'fees_discount' => 0,
    //                     'receipt_amount' => $postData['amount'],
    //                     'total_payable_amount' => $postData['amount'],
    //                     'receipt_date' => date('Y-m-d'),
    //                     'fk_student_id' => $student_id,
    //                     'fk_branchID' => $branchID,
    //                     'receipt_type' => 'Fees_master',
    //                     'payment_mode' => $payment_type,
    //                     'recived_by' => $branchID,
    //                     'role_type' => 'Parent',
    //                     'payment_status' => 'paid',
    //                     'academy_session_id' => $academy_session_id,
    //                     'TxnId' => $TxnId,
    //                     'fk_emi_id' => 0
    //                 );

    //                 if ($fees_recipt_id = $this->FeesCollection_model->collectFessmasterPayment($student_id, $payment_reciept, $fees_data)) {
    //                     $branchName = $this->Branch_model->getBranchDetails($branchID);
    //                     $student_token = $this->Notification_model->getpushNotificationStudentAndNameById($branchID, $student_id);
    //                     // print_r($student_token);exit;
    //                     if (count($student_token) > 0) {
    //                         $payment_date = date('Y-m-d');
    //                         $title = "Payment Successful";
    //                         $message = "Dear Parent,\n\nThis is to inform you that a payment of {$postData['amount']} has been successfully received for {$student_token[0]['full_name']}. The payment was made using {$payment_type} on {$payment_date}. The receipt number for the transaction is {$payment_reciept['receipt_no']}.\n\nThank you.\n\nSincerely,\n";
    //                         $message .= $branchName[0]['branch_name'] ? $branchName[0]['branch_name'] : "Principal";
    //                         pushnotificationCommunication($title, $message, $student_token[0]['device_token'], 'Fees', $branchID);
    //                         $notification_data = array(
    //                             "student_id" => $student_id,
    //                             "fk_branchID" => $branchID,
    //                             "type" => 'student',
    //                             "message" => $message,
    //                             "title" => $title
    //                         );
    //                         $notificationID = $this->Common_model->data_insert('notification_table', $notification_data);
    //                     }
    //                     http_response_code('200');
    //                     $arr = array('Status' => "Success", "data" => $fees_recipt_id);
    //                 } else {
    //                     http_response_code('400');
    //                     $arr = array('Status' => "failed", 'message' => '!ohh someting went Wrong please try Again');
    //                 }

    //                 echo json_encode($arr);
    //                 exit;
    //             }
    //         } catch (Exception $e) {
    //             http_response_code('401');
    //             echo json_encode(array("status" => false, "message" => $e->getMessage()));
    //             exit;
    //         }
    //     }
    // }
    public function collectFessmasterPayment()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $postData   = json_decode(file_get_contents('php://input'), true);
            //print_r($postData);    exit;
            //$postData = $params['arg'];
            $TxnId = $postData['sabpaisaTxnId'];
            $clientTxnId = $postData['clientTxnId'];
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $branchID = $jwtData['branchID'];
                $student_id = $jwtData['ID'];
                $payment_type = 'online';
                $academy_session_id = $postData['session_id'];;
                if ((empty($payment_type) || empty($student_id) || empty($academy_session_id) || $postData['amount']==0)) {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => REQUIRED_FIELD
                    );
                    echo json_encode($arr);
                    exit;
                } else {
                    $payment_reciept = array(
                        'receipt_no' => receiptNumber($branchID),
                        'Fees_info' => 'fess master payment',
                        'fees_discount' => 0,
                        'receipt_amount' => $postData['amount'],
                        'total_payable_amount' => $postData['amount'],
                        'receipt_date' => date('Y-m-d'),
                        'fk_student_id' => $student_id,
                        'fk_branchID' => $branchID,
                        'receipt_type' => 'Fees_master',
                        'payment_mode' => $payment_type,
                        'recived_by' => $branchID,
                        'role_type' => 'Parent',
                        'payment_status' => 'paid',
                        'academy_session_id' => $academy_session_id,
                        'TxnId' => $TxnId,
                        'fk_emi_id' => 0
                    );

                    if ($fees_recipt_id = $this->FeesCollection_model->collectFessmasterPaymentOnline($student_id, $payment_reciept, $clientTxnId)) {
                        //$branchName = $this->Branch_model->getBranchDetails($branchID);
                        $student_token = $this->Notification_model->getpushNotificationStudentAndNameById($branchID, $student_id);
                        // print_r($student_token);exit;
                        if (count($student_token) > 0) {
                            $payment_date = date('Y-m-d');
                            $title = "Payment Successful";
                            $message = "Dear Parent,\n\nThis is to inform you that a payment of {$postData['amount']} has been successfully received for {$student_token[0]['full_name']}. The payment was made using {$payment_type} on {$payment_date}. The receipt number for the transaction is {$payment_reciept['receipt_no']}.\n\nThank you.\n\nSincerely,\n";
                            $message .= $student_token[0]['branch_name'] ? $student_token[0]['branch_name'] : "Principal";
                            pushnotificationCommunication($title, $message, $student_token[0]['device_token'], 'Fees', $branchID);
                            $notification_data = array(
                                "student_id" => $student_id,
                                "fk_branchID" => $branchID,
                                "type" => 'student',
                                "message" => $message,
                                "title" => $title
                            );
                            $notificationID = $this->Common_model->data_insert('notification_table', $notification_data);
                        }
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
    

    public function paymentCallBackUrl()
    {
        
        
        

    }

    public function storeHdfcbeforepaymentGateway()
    {
        //echo 11111111111111; exit;
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['branchID'];
                $student_id = $jwtData['ID'];
                $postData   = json_decode(file_get_contents('php://input'), true);
                $order_id= $postData['order_id'];
                $udf3= $postData['udf3'];
                $udf5= json_decode($postData['udf5'],true);
                $total_fine= $postData['udf6'];
                $fine_details= $postData['udf7'];
                
                if ((empty($order_id) || empty($student_id) || empty($postData['amount'])|| empty($udf5) || $postData['amount']==0)) {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => REQUIRED_FIELD
                    );
                    echo json_encode($arr);
                    exit;
                } else{
                    $orderencpData = [];
                    foreach($udf5 as $order_data)
                    {
                        try {
                          $decpt_orderdata = $this->objOfJwt->DecodeToken($order_data);
                           array_push($orderencpData,$decpt_orderdata);
                        }catch (Exception $e) {
                          http_response_code('403');
                          echo json_encode(array("status" => "Failed", "message" => $e->getMessage()));
                          exit;
                       }
                    }
                    
                        //print_r($orderencpData); exit;



                        $total_due = array_sum(array_column($orderencpData, 'due_amount'));
                        //$total_fine = array_sum(array_column($orderencpData, 'late_fine'));
                        $payableAmount= $total_due+ $total_fine;
                        ///echo "total_due-----$payableAmount =======amount-----".$postData['amount'];
                        if($student_id==$postData['udf3'] &&  $payableAmount==$postData['amount'])
                        {
                            $arr= array(
                            'order_id'=>$postData['order_id'],
                            'order_amount'=>$payableAmount,
                            'student_id'=>$postData['udf3'],
                            'session_id'=>$postData['udf4'],
                            'order_data'=>json_encode($orderencpData),
                            'total_fine'=>$total_fine,
                            'fine_details'=>$fine_details,
                            'branch_id'=>$branchID,
                           );
                            //print_r($arr);exit;
                            if($this->FeesCollection_model->storeHdfcbeforepaymentGateway($arr)){
                                    //http_response_code('200');
                                    $arr = array('Status' => "Success");
                            }else{
                                //http_response_code('400');
                                    $arr = array('Status' => "Failed1");
                            }
                            
                        }
                        else{
                            $arr = array('Status' => "Failed2");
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




        
    }
?>




