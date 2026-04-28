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
class FessReports extends CI_Controller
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

                $fees_helper = new Fees_helper();
                $academy_session_id = $this->input->get("session_id");
                $class = $this->input->get("class");
                $section = $this->input->get("section");
                $student_id = $this->input->get("student_id");
                $duration = $this->input->get("duration");
                $session_start = $duration[0];
                $session_end = $duration[1];
                $student_data = $this->StudentModel->studentDetailsByClassSection($class, $section, $student_id, $branchID, $academy_session_id);
                foreach ($student_data as $key => $students) {
                    $total_paid_amount = 0;
                    $total_upcoming = 0;
                    $total_discount = 0;
                    $upcoming_fees = $fees_helper->getStudentStudentPaidUpcomingFeesFeesReport($students['student_id'], $students['class_id'], $branchID, $session_start, $session_end, $academy_session_id);

                    $upcoming_feescount = count($upcoming_fees);
                    if ($this->FeesCollectionModel->searchStudentTransportfees($branchID, $students['student_id'])) {
                        $trasport_fees = $fees_helper->getTransportFeesDue($students['student_id'], $class, $branchID, $session_start, $session_end, $academy_session_id, $upcoming_feescount);
                        foreach ($trasport_fees as $trasportFees) {
                            array_push($upcoming_fees, $trasportFees);
                        }
                    }
                    usort($upcoming_fees, function ($a, $b) {
                        return new DateTime($a['next_due_date']) <=> new DateTime($b['next_due_date']);
                    });
                    $student_id = $students['student_id'];
                    $getPaidRecipt = $this->FeesCollectionModel->getfeesMasterfees($branchID, $student_id, $academy_session_id, $session_start, $session_end);    
                    $payment_recipt_admission_data = $this->FeesCollectionModel->getReciptDetailsAdmissionDetailsReport($student_id, $academy_session_id);
                    foreach ($upcoming_fees as  $upoming_amount) {
                        $total_upcoming += $upoming_amount['due_amount'];
                    }

                    if (!empty($payment_recipt_admission_data)) {
                        $total_admission_payment = 0;
                        $total_admission_discount = 0;
                        $total_admission_payable_amount = $payment_recipt_admission_data[0]['total_payable_amount'];
                        $total_admission_due = 0;
                        foreach ($payment_recipt_admission_data as  $admission_data) {
                            $total_admission_payment += $admission_data['receipt_amount'];
                            $total_admission_discount += $admission_data['admission_discount'];
                        }
                        $total_admission_due = $total_admission_payable_amount - ($total_admission_payment+$total_admission_discount);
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
                        $total_paid_amount += $paid_amount['total_paid_amount'];
                        $total_discount += $paid_amount['fees_discount'];
                    }
                    $student_data[$key]['admission_payment'] = $total_admission_payment;
                    $student_data[$key]['total_upcoming_amount'] = round($total_upcoming, 2);
                    $student_data[$key]['total_discount'] = $total_discount;
                    $student_data[$key]['total_paid'] = round($total_paid_amount, 2);
                    $student_data[$key]['upcoming_fees'] = $upcoming_fees;
                    $student_data[$key]['admission_details'] = $payment_recipt_admission_data;
                    $student_data[$key]['fees_paid'] = $getPaidRecipt;

                    $student_data[$key]['grand_total_paid'] = round($total_paid_amount, 2);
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
    }
}

