<?php 
//application/controllers/JwtToken.php
    require APPPATH . '/libraries/CreatorJwt.php';
    class TransportDetails extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
             //header('Content-Type: application/json'); 
            //date_default_timezone_set("Asia/Kolkata");
            $this->load->model('Student_model');
            $this->load->model('Transport_model');
            $this->load->model('Common_model');
			 $this->load->helper('main_helper');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, authorization, X-Requested-With');
        }

		public function index()
        {
            $method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
			} else {
				
				$header= $this->input->request_headers();
				try
				{	
					$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);	
					if($jwtData['role'] == 'student')
					{	
						$student_id = $jwtData['ID'];
						$branchID= $jwtData['branchID'];

						$academy_session_id = $this->input->get("session_id");
						$session_details = $this->Common_model->fetch_all_table_new('academy_years',array('id'=>$academy_session_id));
						$session_end= $session_details[0]['end_date'];
						$session_start= $session_details[0]['start_date'];

						$student_data = $this->Transport_model->studentDetailsByClassSection($class = '', $section = '', $student_id,$branchID,$academy_session_id);

						foreach ($student_data as &$student) {
							$total_transportfees_due = 0;
							$total_paid_amount = 0;
							$total_upcoming_amount = 0;
							$startdate = $student_data[0]['start_date'];

							if ($session_start < $startdate) {
								$session_start = $startdate;
							}
							$startyearMonth = substr($session_start, 0, 7);
							$endyearMonth = substr($session_end, 0, 7);
							if ($paid_fees = $this->Transport_model->getStudentPaidTansportFees($student_id, $branchID, $endyearMonth, $startyearMonth)) {
								foreach ($paid_fees as $keys => $receipt) {
									$total_paid_amount += $receipt['amount'];
								}
								$student["paid"] = $paid_fees;
							}else{
								$student["paid"] = [];
							}

							if ($due_fees = $this->Transport_model->getStudentDueTansportFees($student_id, $branchID,$startyearMonth,$student_data[0]['rootCost'])) {
								foreach ($due_fees as $keys => $due) {
									$total_transportfees_due += $due['amount'];
								}
								$student["due"] = $due_fees;
							}

							if ($upcoming = $this->Transport_model->getStudentupcomingTansportFeess($student_id, $branchID,$endyearMonth,$student_data[0]['rootCost'])) {
								foreach ($upcoming as $keys => $upcomings) {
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
						echo json_encode($arr);//exit;
					}else{
						http_response_code('401');
						$arr = array('Status' => "Failed", 'data' => [],'msg'=>'Try To unauthorized Access');
						echo json_encode($arr);exit;
					}
				}
				catch (Exception $e){
					http_response_code('401');
					echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
            }
        }

		public function studentRoutedetails()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
			} else {
				$params = json_decode(file_get_contents('php://input'), true);
				$header= $this->input->request_headers();
				try
				{	
					$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
					if($jwtData['role'] == 'student')
					{
						$student_id =$jwtData['ID'];
						$branchID =$jwtData['branchID'];
						if($data = $this->Transport_model->getStudentrouteDetails($student_id,$branchID))
						{
							http_response_code('200');
							$arr = array('Status' => "Success",'data' => $data,);
						} else {
							$arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
						}
						echo json_encode($arr);exit;
					}else{
						http_response_code('401');
						$arr = array('Status' => "Failed", 'data' => [],'msg'=>'Try To unauthorized Access');
						echo json_encode($arr);exit;
					}
				}
				catch (Exception $e)
				{
					http_response_code('401');
					echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
			}
		}
	}
?>
