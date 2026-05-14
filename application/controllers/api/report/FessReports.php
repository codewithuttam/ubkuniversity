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
class FessReports extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('FeesCollectionModel');
        $this->load->model('FeesReportsModel');
        $this->load->model('CommonModel');
        $this->load->model('StudentModel');
        $this->load->model('StoreModel');
        $this->load->helper('main_helper');
        $this->load->helper('fees_helper');
    }
    public function index()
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
                $academy_session_id = $this->input->get("session_id");
                $class = $this->input->get("class");
                $section = $this->input->get("section");
                $student_id = $this->input->get("student_id");
                $payment_mode = $this->input->get("paymentType");
                $grand_total = 0;
                $fees_type = $this->input->get("fees_typeid");

                $duration = $this->input->get("duration");
                $i = 1;
                $getPaidReciptReport = $this->FeesCollectionModel->getFeesMasterPaidGroupReports($branchID, $student_id, $academy_session_id, $duration, $fees_type, $class, $section, $payment_mode);
                $admission_report = $this->FeesCollectionModel->AdmissionFeesCollection($branchID, $student_id, $academy_session_id, $duration, $fees_type, $class, $section, $payment_mode);
                $getPaidRecipt = array_merge($getPaidReciptReport, $admission_report);
                foreach ($getPaidRecipt as $key => $receipt) {
                    $getPaidRecipt[$key]['index'] = $i;
                    $get_paid = $this->FeesCollectionModel->getFeesMasterPaid($branchID, $class, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
                    $geTransportPaid = $this->FeesCollectionModel->geTransportPaid($receipt['fees_receipt_id'], $payment_mode);
                    $getStorepaid  = $this->StoreModel->getstudentSelling($academy_session_id, $branchID, $receipt['fees_receipt_id']);
                    $mergeFeesTransport = array_merge($get_paid, $geTransportPaid);
                    $mergeFeesTransport_store = array_merge($mergeFeesTransport, $getStorepaid);
                    if (count($mergeFeesTransport_store) > 0) {
                        $getPaidRecipt[$key]["details"] = $mergeFeesTransport_store;
                    }
                    $i++;
                }
                if (!empty($getPaidRecipt)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "data" => $getPaidRecipt, 'grand_total' => $grand_total);
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Failed", "data" => []);
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function monthlyFeesCollectionAmount()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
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
                $monthly_fees_collection = $this->FeesReportsModel->monthlyFeesCollectionAmount($branchID);
                echo json_encode($monthly_fees_collection);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function getfeesReportsForAdmin()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            $academy_session_id = $this->input->get("session_id");
            $class = $this->input->get("class");
            $section = $this->input->get("section");
            $student_id = $this->input->get("student_id");
            $duration = $this->input->get("duration");
            $report_type = $this->input->get("report_type");
            //$session_start = $duration[0];
            //$session_end = $duration[1];
            $student_data = $this->StudentModel->studentDetailsByClassSection($class, $section, $student_id, $branchID, $academy_session_id);
            foreach ($student_data as $key => $students) {

                $student_id = $students['student_id'];
                $total_paid_amount = 0;
                $total_upcoming = 0;
                $total_discount = 0;
                 $sessionDetails = $this->CommonModel->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
                 $session_start = $sessionDetails[0]['start_date'];
                 $session_end = (isset($sessionDetails[0]['end_date']) && $sessionDetails[0]['end_date'] > date('Y-m-d')) ?  date('Y-m-d'):$sessionDetails[0]['end_date'] ;
                $upcoming_fees_data = $this->upcomingFees($students, $branchID, $session_start, $session_end, $academy_session_id);
                $upcoming_fees = $upcoming_fees_data['upcoming_fees'];
                $total_upcoming = $upcoming_fees_data['total_upcoming'];


                $payment_recipt_data =  $this->paymentRecipt($branchID, $student_id, $academy_session_id, $report_type);
                $total_paid_amount = $payment_recipt_data['total_paid_amount'];
                $total_discount = $payment_recipt_data['total_discount'];
                $total_upcoming += $payment_recipt_data['total_upcoming'];
                $payment_recipt_admission_data = $payment_recipt_data['admission_details'];
                $getPaidRecipt = $payment_recipt_data['fees_paid'];
                $total_admission_payment = $payment_recipt_data['admission_payment'];
                $totalfine_recived = $payment_recipt_data['totalfine_recived'];


                $student_data[$key]['admission_payment'] = $total_admission_payment;
                $student_data[$key]['totalfine_recived'] = $totalfine_recived;
                $student_data[$key]['total_upcoming_amount'] = round($total_upcoming, 2);
                $student_data[$key]['total_discount'] = $total_discount;
                $student_data[$key]['total_paid'] = round($total_paid_amount, 2);
                $student_data[$key]['upcoming_fees'] = array_merge($upcoming_fees, $payment_recipt_data['upcoming_fees']);
                $student_data[$key]['admission_details'] = $payment_recipt_admission_data;
                $student_data[$key]['fees_paid'] = $getPaidRecipt;

                $student_data[$key]['grand_total_paid'] = round($total_paid_amount + $total_admission_payment, 2);
            }
            http_response_code('200');
            $arr = array('Status' => "Success", "data" => $student_data);
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }


    private function upcomingFees(array $students, int $branchID, string $session_start, string $session_end, int $academy_session_id)
    {
        $fees_helper = new Feeshelper();

        $upcoming_fees = $fees_helper->getStudentStudentPaidUpcomingFeesFeesReport($students['student_id'], $students['class_id'], $branchID, $session_start, $session_end, $academy_session_id);
        $upcoming_feescount = count($upcoming_fees);
        if ($this->FeesCollectionModel->searchStudentTransportfees($branchID, $students['student_id'])) {
            $trasport_fees = $fees_helper->getTransportFeesDue($students['student_id'], $students['class_id'], $branchID, $session_start, $session_end, $academy_session_id, $upcoming_feescount);
            foreach ($trasport_fees as $trasportFees) {
                array_push($upcoming_fees, $trasportFees);
            }
        }
        usort($upcoming_fees, function ($a, $b) {
            return new DateTime($a['next_due_date']) <=> new DateTime($b['next_due_date']);
        });
        $total_upcoming = 0;
        foreach ($upcoming_fees as  $upoming_amount) {
            $total_upcoming += $upoming_amount['due_amount'];
        }

        return ['upcoming_fees' => $upcoming_fees, 'total_upcoming' => $total_upcoming];
    }
    private function paymentRecipt(int $branchID, int $student_id, int $academy_session_id, string $report_type)
    {
        $getPaidRecipt = $this->FeesCollectionModel->getfeesMasterfees($branchID, $student_id, $academy_session_id, $report_type);
        $payment_recipt_admission_data = $this->FeesCollectionModel->getReciptDetailsAdmissionDetailsReport($student_id, $academy_session_id);

        $total_discount = 0;
        $upcoming_fees = [];
        $total_upcoming = 0;
        $total_paid_amount = 0;
        $totalfine_recived = 0;
        if (!empty($payment_recipt_admission_data)) {
            $total_admission_payment = 0;
            $total_admission_discount = 0;
            $total_admission_payable_amount = $payment_recipt_admission_data[0]['total_payable_amount'];
            $total_admission_due = 0;
            foreach ($payment_recipt_admission_data as  $admission_data) {
                $total_admission_payment += $admission_data['receipt_amount'];
                $total_admission_discount += $admission_data['admission_discount'];
            }
            $total_admission_due = $total_admission_payable_amount - ($total_admission_payment + $total_admission_discount);
            $total_discount += $total_admission_discount;

            if ($total_admission_due > 0) {
                $admission_due_arr = [
                    'fees_name' => 'Admission Due',
                    'due_amount' => $total_admission_due,
                    'next_due_date' => $admission_data['next_due_date']
                ];
                array_push($upcoming_fees, $admission_due_arr);
                $total_upcoming += $total_admission_due;
            }
        } else {
            $total_admission_payment = 0;
        }
        foreach ($getPaidRecipt as  $paid_amount) {
            if ($paid_amount['payment_status'] == 'partially_paid' && $paid_amount['due_amount'] > 0) {
                $admission_due_arr = [
                    'fees_name' => 'Partially paid dues for Recipt No: ' . $paid_amount['receipt_no'],
                    'due_amount' => $paid_amount['due_amount'],
                    'next_due_date' => $paid_amount['next_due_date']
                ];
                array_push($upcoming_fees, $admission_due_arr);
                $total_upcoming += $paid_amount['due_amount'];
            }
            $total_paid_amount += $paid_amount['total_paid_amount'];
            $total_discount += $paid_amount['fees_discount'];
            $totalfine_recived += $paid_amount['total_fine'];
        }
        return ['total_paid_amount' => $total_paid_amount, 'total_upcoming' => $total_upcoming, 'total_discount' => $total_discount, 'admission_details' => $payment_recipt_admission_data, 'fees_paid' => $getPaidRecipt, 'admission_payment' => $total_admission_payment, 'upcoming_fees' => $upcoming_fees, 'totalfine_recived' => $totalfine_recived];
    }
    public function studentLedger()
    {
        $fees_helper = new Feeshelper();
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = ($jwtData['role'] == 'school') ? $jwtData['ID'] : $jwtData['branchID'];
            $student_id = $this->input->get('student_id');
            $academy_session_id = $this->input->get('session_id');

            if (empty($academy_session_id) || empty($student_id)) {
                echo json_encode(array('Status' => "Success", "msg" => REQUIRED_FIELD));
                exit;
            }

            $studentInfo = $this->FeesCollectionModel->getStudentinformation($branchID, $student_id);
            $class = $studentInfo[0]['class_id'];
            $sessionDetails = $this->CommonModel->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
            $today = date('Y-m-d');

            $sessionEnd = (
                !empty($sessionDetails[0]['end_date']) &&
                $sessionDetails[0]['end_date'] < $today
            )
            ? $sessionDetails[0]['end_date']
            : $today;
            // 1. Get Upcoming Fees (Including Transport and Previous Dues)
            $upcomingFees = $this->getUpcomingFeesData($student_id, $class, $branchID, $sessionEnd, $academy_session_id, $fees_helper);

            // 2. Get Admission Dues
            $upcomingFees = $this->getAdmissionDuesData($student_id, $academy_session_id, $upcomingFees);

            // 3. Get and Process Paid Receipts
            $paidReceipts = $this->getPaidReceiptsData($branchID, $student_id, $class, $academy_session_id);

            // 4. Generate Monthly Report and Totals
            $latedata = $this->CommonModel->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
            $finalReport = $this->calculateMonthlySummary($upcomingFees, $paidReceipts, $branchID, $latedata, $fees_helper);

            $receiptInfo = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
            
            echo json_encode(array(
                'Status' => "Success",
                'grand_total' => $finalReport['grand_total'],
                'total_report' => $finalReport['monthly_report'],
                'receipt_info' => $receiptInfo,
                "data" => $studentInfo
            ));
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
        }
    }

    private function getUpcomingFeesData(int $student_id, int $class, int $branchID, string $sessionEnd, int $academy_session_id, FeesHelper $fees_helper)
    {
        $searchDate = date('Y-m-d');
        $upcoming_fees = $fees_helper->getstudentLedgerUpcomingReport($student_id, $class, $branchID, $searchDate, $sessionEnd, $academy_session_id);

        if ($this->FeesCollectionModel->searchStudentTransportfees($branchID, $student_id)) {
            $transport_fees = $fees_helper->getTransportFeesstudentLedger($student_id, $class, $branchID, $searchDate, $sessionEnd, $academy_session_id, count($upcoming_fees));
            $upcoming_fees = array_merge($upcoming_fees, $transport_fees);
        }

        if ($student_history = $this->FeesCollectionModel->student_history($student_id, $academy_session_id)) {
            foreach ($student_history as $previous_session) {
                $previous_due = $fees_helper->getstudentLedgerUpcomingReport($student_id, $previous_session['class_id'], $branchID, $previous_session['start_date'], $previous_session['end_date'], $previous_session['session_id']);
                if (count($previous_due) > 0) {
                    $upcoming_fees = array_merge($upcoming_fees, $previous_due);
                }
            }
        }
        return $upcoming_fees;
    }

    private function getAdmissionDuesData(int $student_id, int $academy_session_id, array $upcomingFees)
    {
        $admissionDetails = $this->FeesCollectionModel->getstudentLeadgerAdmissionDetails($student_id, $academy_session_id);
        if (!empty($admissionDetails)) {
            $totalPayment = 0;
            $totalDiscount = 0;
            $totalPayable = $admissionDetails[0]['total_payable_amount'];
            $totalDue = 0;
            $appliedReceipts = [];

            foreach ($admissionDetails as $data) {
                $totalPayment += $data['receipt_amount'];
                if (!isset($appliedReceipts[$data['receipt_no']])) {
                    $totalDiscount += (float)$data['admission_discount'];
                    $appliedReceipts[$data['receipt_no']] = true;
                }
            }

            $totalDue = $totalPayable - ($totalPayment + $totalDiscount);
            if ($totalDue > 0) {
                $upcomingFees[] = [
                    'payable_amount' => $totalPayable,
                    'fees_name' => 'Admission Due',
                    'due_amount' => $totalDue,
                    'paid_amount' => ($totalPayment + $totalDiscount),
                    'next_due_date' => end($admissionDetails)['next_due_date'],
                    'filiter_date' => end($admissionDetails)['next_due_date'],
                    'payment_status' => 'partially_paid'
                ];
            }
        }
        return $upcomingFees;
    }

    private function getPaidReceiptsData(int $branchID, int $student_id, int $class, int $academy_session_id)
    {
        $masterFees = $this->FeesCollectionModel->getfeesMasterfees($branchID, $student_id, $academy_session_id, 'ledger');
        $paidReceipts = [];

        foreach ($masterFees as $receipt) {
            if (in_array($receipt['receipt_type'], ['book_late_fine', 'store_payment', 'partially_paid'])) {
                $paidReceipts[] = $receipt;
            }
            $feesPaid = $this->FeesCollectionModel->getFeesMasterPaid($branchID, $class, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
            $transportPaid = $this->FeesCollectionModel->getFeesTrasportPaid($branchID, $student_id, $academy_session_id,  $receipt['fees_receipt_id']);
            //print_r($transportPaid);exit;
            if (count($feesPaid) > 0 ) {
                $paidReceipts = array_merge($paidReceipts, $feesPaid); 
            }
            if (count($transportPaid) > 0) {
                $paidReceipts = array_merge($paidReceipts, $transportPaid);
            }
        }
        //print_r($paidReceipts);exit;
        $receiptDueApplied = [];
        $receiptDiscountApplied = [];
        foreach ($paidReceipts as $key => $row) {
            if (!isset($row['receipt_id']) || !isset($row['filiter_date'])) continue;

            $receiptId = (string)$row['receipt_id'];
            $receiptKey = $receiptId . '|' . (string)$row['filiter_date'];
            if (isset($receiptDiscountApplied[$receiptId])) {
                $paidReceipts[$key]['fees_discount'] = '0.00';
                $paidReceipts[$key]['receipt_amount'] = '0.00';
            } else {
                $receiptDiscountApplied[$receiptId] = true;
                if (isset($row['fees_discount'])){
                    $paidReceipts[$key]['fees_discount'] = number_format($row['fees_discount'], 2, '.', '');
                }
                if (isset($row['receipt_amount'])){
                    $paidReceipts[$key]['receipt_amount'] = number_format($row['receipt_amount'], 2, '.', '');
                }
            }
            if (isset($receiptDueApplied[$receiptKey])) {
                $paidReceipts[$key]['due_amount'] = '0.00';
                $paidReceipts[$key]['late_fine'] = '0.00';
            } else {
                $receiptDueApplied[$receiptKey] = true;
                if (isset($row['due_amount'])){
                    $paidReceipts[$key]['due_amount'] = number_format($row['due_amount'], 2, '.', '');
                }
                if (isset($row['late_fine'])){
                    $paidReceipts[$key]['late_fine'] = number_format($row['late_fine'], 2, '.', '');
                }
            }
        }
        return $paidReceipts;
    }

    private function calculateMonthlySummary( array $upcomingFees, array $paidReceipts, int $branchID, array $latedata, FeesHelper $fees_helper)
    {
        // echo "<pre>";
        // print_r($paidReceipts);exit;


        usort($upcomingFees, function ($a, $b) {
            return new DateTime($a['next_due_date']) <=> new DateTime($b['next_due_date']);
        });

        $monthlyUpcoming = [];
        $monthMap = [];
        foreach ($upcomingFees as $fee) {
            $monthKey = date('Y-m', strtotime($fee['next_due_date']));
            if (!isset($monthMap[$monthKey])) {
                $monthMap[$monthKey] = count($monthlyUpcoming);
                $monthlyUpcoming[] = [
                    'titel' => '', 'group_name' => '', 'id' => strtotime($monthKey),
                    'next_due_date' => $fee['next_due_date'], 'filiter_date' => $fee['next_due_date'],
                    'count' => 0, 'due_amount' => 0.0, 'amount' => 0.0, 'total_late_fine' => 0.0, 'payment_type' => 'due'
                ];
            }
            $idx = $monthMap[$monthKey];
            $monthlyUpcoming[$idx]['group_name'] .= ($fee['fees_name'] ?? '') . '-' . ($fee['group_name'] ?? '') . ', ';
            $monthlyUpcoming[$idx]['count'] += 1;
            $monthlyUpcoming[$idx]['due_amount'] += (float)($fee['due_amount'] ?? 0);
            $monthlyUpcoming[$idx]['amount'] += (float)($fee['due_amount'] ?? 0);

            if (!empty($latedata) && isset($fee['fees_name']) && stripos($fee['fees_name'], 'admission') === false) {
                $monthlyUpcoming[$idx]['total_late_fine'] += (float)$fees_helper->checkfine($latedata[0]['fine_type'], $fee['next_due_date'], $branchID);
            }
        }

        $admissionDetails = $this->FeesCollectionModel->getstudentLeadgerAdmissionDetails($this->input->get('student_id'), $this->input->get('session_id'));
        $totalReport = array_merge($monthlyUpcoming, $admissionDetails, $paidReceipts);
        // echo "<pre>";    
        // print_r($paidReceipts);exit;
        usort($totalReport, function ($a, $b) {
            return new DateTime($a['filiter_date']) <=> new DateTime($b['filiter_date']);
        });

        $grouped = [];
        foreach ($totalReport as $item) {
            if (!isset($item['filiter_date'])) continue;
            $mKey = substr($item['filiter_date'], 0, 7);
            if (!isset($grouped[$mKey])) {
                $grouped[$mKey] = ['month' => date('F Y', strtotime($mKey . '-01')), 'items' => []];
            }
            $grouped[$mKey]['items'][] = $item;
        }

        ksort($grouped);
        $finalReportData = [];
        $grandFine = $grandDue = $grandPaid = 0.0;

        foreach ($grouped as $group) {
            $mDue = $mLate = $mPaid = $mDiscount = 0.0;
            foreach ($group['items'] as $item) {
                $isDue = (isset($item['payment_type']) && $item['payment_type'] === 'due');
                $isPaid = (isset($item['payment_type']) && $item['payment_type'] === 'paid') || 
                          (isset($item['payment_status']) && in_array($item['payment_status'], ['partially_paid', 'paid'])) ||
                          (isset($item['receipt_type']) && $item['receipt_type'] === 'store_payment');

                if ($isDue) {
                    $mDue += (float)($item['due_amount'] ?? 0) + (float)($item['total_late_fine'] ?? 0);
                    $mLate += (float)($item['total_late_fine'] ?? 0);
                }
                if ($isPaid) {
                    if (isset($item['payment_status']) && $item['payment_status'] === 'partially_paid' && ($item['fees_name'] ?? '') !== 'Admission Fees') {
                        $mDue += (float)($item['due_amount'] ?? 0);
                    }
                    $mPaid += (float)($item['receipt_amount'] ?? 0);
                    $mLate += (float)($item['late_fine'] ?? 0);
                    $mDiscount += (float)($item['fees_discount'] ?? 0) + (float)($item['admission_discount'] ?? 0);
                }
            }
            $finalReportData[] = [
                'month' => $group['month'], 'due_amount' => number_format($mDue, 2, '.', ''),
                'late_fine' => number_format($mLate, 2, '.', ''), 'total_paid' => number_format($mPaid, 2, '.', ''),
                'total_discount' => number_format($mDiscount, 2, '.', ''), 'items' => $group['items']
            ];
            $grandFine += $mLate; $grandDue += $mDue; $grandPaid += $mPaid;
        }

        return [
            'monthly_report' => $finalReportData,
            'grand_total' => [[
                'grand_total_fine' => number_format($grandFine, 2, '.', ''),
                'grand_total_due' => number_format($grandDue, 2, '.', ''),
                'grand_total_paid' => number_format($grandPaid, 2, '.', '')
            ]]
        ];
    }

   

  
}
