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
                $session_start = $duration[0];
                $session_end = $duration[1];
                $student_data = $this->StudentModel->studentDetailsByClassSection($class, $section, $student_id, $branchID, $academy_session_id);
                foreach ($student_data as $key => $students) {

                    $student_id = $students['student_id'];
                    $total_paid_amount = 0;
                    $total_upcoming = 0;
                    $total_discount = 0;

                    $upcoming_fees_data = $this->upcomingFees($students, $branchID, $session_start, $session_end, $academy_session_id);
                    $upcoming_fees = $upcoming_fees_data['upcoming_fees'];
                    $total_upcoming = $upcoming_fees_data['total_upcoming'];


                    $payment_recipt_data =  $this->paymentRecipt($branchID, $student_id, $academy_session_id, $report_type);
                    $total_paid_amount = $payment_recipt_data['total_paid_amount'];
                    $total_discount = $payment_recipt_data['total_discount'];
                    $total_upcoming+= $payment_recipt_data['total_upcoming'];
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
    private function paymentRecipt(int $branchID, int $student_id, int $academy_session_id,string $report_type)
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
                    'fees_start_date' => '---'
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
                    'fees_name' => 'Partially paid dues for Recipt No: '.$paid_amount['receipt_no'],
                    'due_amount' => $paid_amount['due_amount'],
                    'fees_start_date' => '---'
                ];
                array_push($upcoming_fees, $admission_due_arr);
                $total_upcoming += $paid_amount['due_amount'];
            }
            $total_paid_amount += $paid_amount['total_paid_amount'];
            $total_discount += $paid_amount['fees_discount'];
            $totalfine_recived += $paid_amount['total_fine'];
        }
        return ['total_paid_amount' => $total_paid_amount, 'total_upcoming' => $total_upcoming, 'total_discount' => $total_discount,'admission_details' => $payment_recipt_admission_data,'fees_paid' => $getPaidRecipt,'admission_payment' => $total_admission_payment,'upcoming_fees' => $upcoming_fees,'totalfine_recived' => $totalfine_recived];
        
    }
}
