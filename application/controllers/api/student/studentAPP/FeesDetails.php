<?php
//application/controllers/JwtToken.php
require APPPATH . '/libraries/CreatorJwt.php';
class FeesDetails extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->objOfJwt = new CreatorJwt();
		//date_default_timezone_set("Asia/Kolkata");
		$this->load->model('FeesCollection_model');
		$this->load->model('Common_model');
		$this->load->helper('main_helper');
		$this->load->helper('fees_helper');
		//header('Access-Control-Allow-Origin: *');
		//header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
		//header('Access-Control-Max-Age: 1000');
		//header('Access-Control-Allow-Headers: Content-Type, authorization, X-Requested-With');
	}

	public function index()
	{
		$fees_helper = new Fees_helper();
		$todayDate =  Date("Y-m-d");
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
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


				$latedata = $this->Common_model->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
				$student_id = $jwtData['ID'];
				$searchDate = $params['search_date'];
				$class = $params['class_id'];
				$academy_session_id = $params['session_id'];
				if (empty($academy_session_id) || empty($student_id) || empty($searchDate) || empty($class) || $class == 0) {
					$arr = array('Status' => "Success", "msg" => "please entered all required field");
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
					$payment_recipt_data = $this->FeesCollection_model->getReciptDetailsAdmissionDetails($student_id, $branchID);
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
									// $fees_master['fess_amount']=$fees_master['due_amount'];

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
						$arr = array('Status' => "Success",  "data" => $getStudentinformation, "emi_data" => $getStudentFeesDetails, "upcoming_payments" => $upcoming_fees, "Paid_fees" => $getPaidRecipt, 'payment_recipt_data' => $payment_recipt_data);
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
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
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
				$latedata = $this->Common_model->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
				$student_id = $jwtData['ID'];
				$searchDate = $params['search_date'];
				$class = $params['class_id'];
				$academy_session_id = $params['session_id'];
				if (empty($academy_session_id) || empty($student_id) || empty($searchDate) || empty($class) || $class == 0) {
					$arr = array('Status' => "Success", "msg" => "please entered all required field");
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
					$payment_recipt_data = $this->FeesCollection_model->getReciptDetailsAdmissionDetails($student_id, $branchID);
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
								'children' => [],
								'childrenEnc' => []
							];
						}
						//$fees_name_str.= $fee['fees_name'] . ', ';
						//$fees_title_str = rtrim($fees_name_str, ', ');
						$index = $monthMap[$monthKey];
						@$monthlySummary_upcoming[$index]['group_name'] .=  $fee['fees_name'].'-'.$fee['group_name'] . ', ';
						$monthlySummary_upcoming[$index]['children'][] = $fee;
						$monthlySummary_upcoming[$index]['childrenc'][] = $this->objOfJwt->GenerateToken($fee);
						$monthlySummary_upcoming[$index]['count'] += 1;
						$monthlySummary_upcoming[$index]['total_due_amount'] += $fee['due_amount'];
						$monthlySummary_upcoming[$index]['total_late_fine']= $fees_helper->checkfine($latedata[0]['fine_type'], $fee['next_due_date'],$branchID);
					}


					

					//$final_arry_upcoming = [];
					// foreach ($fees_by_month as $month_year => $fees) {
					// 	//echo "Month: " . $month_year . ", Fees due: " . count($fees) . "<br>";
					// 	$final_arry_upcoming['Month'.$month_year];
					// 	foreach ($fees as $fee) {
					// 		echo " - " . $fee['fees_name'] . " (" . $fee['group_name'] . "): ₹" . number_format($fee['due_amount'], 2) . "<br>";
					// 	}
					// 	echo "<br>";
					// }
					// echo "<pre>";
					// print_r($monthlySummary);
					// exit;

					
					if (count($getStudentinformation) > 0 || count($getStudentFeesDetails) || count($upcoming_fees) || count($getPaidRecipt)) {
						http_response_code('200');
						$arr = array('Status' => "Success",  "data" => $getStudentinformation, "emi_data" => $getStudentFeesDetails, "upcoming_payments" => $monthlySummary_upcoming, "Paid_fees" => $getPaidRecipt, 'payment_recipt_data' => $payment_recipt_data,'receipt_info'=>$receipt_info);
					} else {
						http_response_code('400');
						$arr = array('Status' => "Success",  "data" => $getStudentinformation, "emi_data" => [], "upcoming_payments" => [], "Paid_fees" => [], 'payment_recipt_data' => [],'receipt_info'=>[]);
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
		// public function payment_recipt()
        // {     
		// 	$method = $this->input->server('REQUEST_METHOD');
		// 	if ($method != 'GET') {
		// 		echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
		// 	} else {   
		// 		$header= $this->input->request_headers();
        //      try
		// 		 {
		// 			$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
		// 			$student_id = $jwtData['ID'];
		// 			$branchID = $jwtData['branchID'];
		// 			$admission_id = $this->input->get('admission_id');
		// 			if ( empty($admission_id) ||empty($branchID)) {
		// 				http_response_code('400');
		// 				$arr = array(
		// 					'Status' => "Failed",
		// 					"msg" => "please entered all required field"
		// 				);
		// 		     }else{
		// 				if($payment_recipt_data= $this->FeesCollection_model->getReciptDetails($admission_id,$branchID))
		// 				{
		// 					$receipt_info= $this->Common_model->fetch_all_table_new('fee_receipt_info',array('fk_branchID'=>$branchID));
		// 					$receipt_settings= $this->FeesCollection_model->receipt_settings($branchID);
		// 					http_response_code('200');
		// 					$arr = array('Status' => "Success","paymentInfo" => $payment_recipt_data,'receipt_info'=>$receipt_info,'receipt_settings'=>$receipt_settings);
		// 				}else{
		// 					http_response_code('400');
		// 					$arr = array('Status' => "failed","data" => []);
		// 				}
		// 		    }
		// 			echo json_encode($arr);
		// 		}
		// 		catch (Exception $e){
		// 		http_response_code('401');
		// 		echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
		// 		}
		// 	}		 
		// }
	public function payment_recipt()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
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
				$admission_id = $this->input->get('admission_id');
				if (empty($admission_id) || empty($branchID)) {
					http_response_code('200');
					$arr = array(
						'Status' => "Failed",
						"msg" => "please entered all required field"
					);
				} else {
					if ($payment_recipt_data = $this->FeesCollection_model->getReciptDetails($admission_id, $branchID)) {
						$receipt_info = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
						$paymentHistory = $this->FeesCollection_model->paymentHistory($admission_id,$branchID);
						$receipt_settings = $this->FeesCollection_model->receipt_settings($branchID);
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
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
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
				$student_id=$jwtData['ID'];
				$receipt_id = $this->input->get('receipt_id');
				$receipt_info = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
				$receipt_settings = $this->FeesCollection_model->receipt_settings($branchID);
				$getStudentinformation = $this->FeesCollection_model->getStudentinformation($branchID, $student_id);
				if (empty($receipt_id) || empty($branchID)) {
					http_response_code('500');
					$arr = array(
						'Status' => "Failed",
						"msg" => "please entered all required field"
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
		

	
	// public function payment_recipt()
	// {
	// 	$method = $this->input->server('REQUEST_METHOD');
	// 	if ($method != 'GET') {
	// 		echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
	// 		exit;
	// 	} else {
	// 		$header = $this->input->request_headers();
	// 		try {
	// 			$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
	// 			$student_id = $jwtData['ID'];
	// 			$branchID = $jwtData['branchID'];
	// 			$emi_id = $this->input->get('emi_id');
	// 			if (empty($emi_id) || empty($branchID)) {
	// 				http_response_code('400');
	// 				$arr = array(
	// 					'Status' => "Failed",
	// 					"msg" => "please entered all required field"
	// 				);
	// 			} else {
	// 				if ($payment_recipt_data = $this->FeesCollection_model->getReciptDetails($emi_id, $branchID)) {
	// 					$receipt_info = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
	// 					$receipt_settings = $this->FeesCollection_model->receipt_settings($branchID);
	// 					http_response_code('200');
	// 					$arr = array('Status' => "Success", "paymentInfo" => $payment_recipt_data, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings);
	// 				} else {
	// 					http_response_code('400');
	// 					$arr = array('Status' => "failed", "data" => []);
	// 				}
	// 			}
	// 			echo json_encode($arr);
	// 		} catch (Exception $e) {
	// 			http_response_code('401');
	// 			echo json_encode(array("status" => false, "message" => $e->getMessage()));
	// 			exit;
	// 		}
	// 	}
	// }
	// public function getReciptDetailsFeesMaster()
	// {
	// 	$method = $this->input->server('REQUEST_METHOD');
	// 	if ($method != 'GET') {
	// 		echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
	// 		exit;
	// 	} else {
	// 		$header = $this->input->request_headers();
	// 		try {
	// 			$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);

	// 			$student_id = $jwtData['ID'];
	// 			$branchID = $jwtData['branchID'];
	// 			$receipt_id = $this->input->get('receipt_id');
	// 			if (empty($receipt_id) || empty($branchID)) {
	// 				http_response_code('400');
	// 				$arr = array(
	// 					'Status' => "Failed",
	// 					"msg" => "please entered all required field"
	// 				);
	// 			} else {
	// 				if ($payment_recipt_data = $this->FeesCollection_model->getReciptDetailsFeesMaster($receipt_id, $branchID)) {
	// 					$receipt_info = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
	// 					$receipt_settings = $this->FeesCollection_model->receipt_settings($branchID);
	// 					http_response_code('200');
	// 					$arr = array('Status' => "Success", "paymentInfo" => $payment_recipt_data, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings);
	// 				} else {
	// 					http_response_code('400');
	// 					$arr = array('Status' => "failed", "data" => []);
	// 				}
	// 			}
	// 			echo json_encode($arr);
	// 		} catch (Exception $e) {
	// 			http_response_code('401');
	// 			echo json_encode(array("status" => false, "message" => $e->getMessage()));
	// 			exit;
	// 		}
	// 	}
	// }
}
