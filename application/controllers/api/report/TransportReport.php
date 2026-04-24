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
    class TransportReport extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();;
            $this->load->model('Student_model');
            $this->load->model('Transport_model');
            $this->load->model('Common_model');
             $this->load->helper('main_helper');
             $this->load->helper('fees_helper');
        }

        public function index()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                
                $header= $this->input->request_headers();
                try
                {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $branchID = $jwtData['ID'];
                    }else{
                        $branchID = $jwtData['branchID'];
                    }
                    $academy_session_id = $this->input->get("session_id");
                    $class = $this->input->get("class");
                    $section = $this->input->get("section");
                    $student_id = $this->input->get("student_id");
                    $duration= $this->input->get("duration");
                    $session_start =$duration[0];
                    $session_end =$duration[1];
                    $student_data = $this->Transport_model->studentDetailsByClassSection($class, $section, $student_id,$branchID,$academy_session_id);
                    $session_details = $this->Common_model->fetch_all_table_new('academy_years',array('id'=>$academy_session_id));
                    $academic_session_end= $session_details[0]['end_date'];
                    foreach ($student_data as &$student) {
                        $total_transportfees_due = 0;
                        $total_paid_amount = 0;
                        $total_upcoming_amount = 0;
                        $startdate = $student['start_date'];

                        if ($session_start < $startdate) {
                            $session_start = $startdate;
                        }
                        $startyearMonth = substr($session_start, 0, 7);
                        $endyearMonth = substr($session_end, 0, 7);
                        if ($paid_fees = $this->Transport_model->getStudentPaidTansportFees($student['student_id'], $branchID, $endyearMonth, $startyearMonth)) {
                            foreach ($paid_fees as  $receipt) {
                                $total_paid_amount += $receipt['amount'];
                            }

                            $student["paid"] = $paid_fees;
                        }else{
                            $student["paid"] = null;
                        }
                        if ($due_fees = $this->Transport_model->getStudentDueTansportFees($student['student_id'], $branchID,$startyearMonth,$student['rootCost'])) {
                            foreach ($due_fees as  $due) {
                                $total_transportfees_due += $due['amount'];
                            }
                            $student["due"] = $due_fees;
                        }
                        if($academic_session_end <= $endyearMonth)
                        {
                            $endyearMonth = $academic_session_end;
                        }
                        if ($upcoming = $this->Transport_model->getStudentupcomingTansportFeess($student['student_id'], $branchID,$endyearMonth,$student['rootCost'])) {
                            foreach ($upcoming as $upcomings) {
                                $total_upcoming_amount += $upcomings['amount'];
                            }
                            $student["upcoming"] = $upcoming;
                        }
                            $student['total_paid'] = round($total_paid_amount, 2);
                            $student['total_due'] = round($total_transportfees_due, 2);
                            $student['total_upcoming_amount'] = round($total_upcoming_amount, 2);
                    }
                    http_response_code('200');
                    $arr = array('Status' => "Success","data" => $student_data);
                    echo json_encode($arr);
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
            }
           
        }
    }

