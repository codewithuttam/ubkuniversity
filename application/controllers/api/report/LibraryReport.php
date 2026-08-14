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
class LibraryReport extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('CommonModel');
        $this->load->model('LibraryModel');
        $this->load->helper('main_helper');
        $this->load->helper('fees_helper');
    }
    public function libraryReport()
    {
        $fees_helper = new Feeshelper();
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        }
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
            $duration = $this->input->get("duration");
            $libary_reports =  $this->LibraryModel->libraryReport($branchID, $academy_session_id, $student_id, $duration, $class, $section);


            if ($libary_reports) {
                foreach ($libary_reports as $key => $libary_reports_data) {

                    $isreturn = (int) $libary_reports_data['is_returned'];
                    $date_now = date('Y-m-d');
                    $return_date = $libary_reports_data['return_date'];

                    // Default values
                    $libary_reports[$key]['fine_payment_status'] = 'no_fine';
                    $libary_reports[$key]['fine_due'] = 0;

                    /*
                * CASE 1:
                * Book is NOT returned and overdue
                */
                    if ($isreturn === 0 && $date_now > $return_date) {

                        $fineAmount = $fees_helper->calculateLibaryFine(
                            $libary_reports_data['perday_fine'],
                            $return_date
                        );

                        if ($fineAmount > 0) {

                            $libary_reports[$key]['late_fine'] = $fineAmount;
                            $libary_reports[$key]['fine_payment_status'] = 'unpaid';
                            $libary_reports[$key]['fine_due'] = $fineAmount;
                        }
                    }

                    /*
                    * CASE 2:
                    * Book is already returned
                    */
                    if ($isreturn === 1) {

                        $lateFine = (float) ($libary_reports_data['late_fine'] ?? 0);
                        $receiptId = $libary_reports_data['fine_receipt_id'] ?? null;

                        // Fine exists
                        if ($lateFine > 0) {

                            // Fine has been paid
                            if (!empty($receiptId)) {

                                $libary_reports[$key]['fine_payment_status'] = 'paid';
                                $libary_reports[$key]['fine_due'] = 0;
                            } else {

                                // Fine exists but not paid
                                $libary_reports[$key]['fine_payment_status'] = 'unpaid';
                                $libary_reports[$key]['fine_due'] = $lateFine;
                            }
                        } else {

                            // No fine
                            $libary_reports[$key]['fine_payment_status'] = 'no_fine';
                            $libary_reports[$key]['fine_due'] = 0;
                        }
                    }
                }
                http_response_code('200');
                $arr = array('Status' => "Success", "data" => $libary_reports);
            } else {
                http_response_code('200');
                $arr = array('Status' => "Failed", "data" => []);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
        }
    }
}
