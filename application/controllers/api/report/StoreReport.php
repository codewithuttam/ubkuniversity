<?php 
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';

class StoreReport extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->objOfJwt = new CreatorJwt();
		$this->load->model('Common_model');
		$this->load->model('Store_model');
		$this->load->helper('main_helper');
		//header('Access-Control-Allow-Origin: *');
		//header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
		//header('Access-Control-Max-Age: 1000');
		//header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
	}

	// public function dailystoreReport()
	// {
	// 	$method = $this->input->server('REQUEST_METHOD');
	// 	if ($method != 'GET') {
	// 		echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
	// 	} else {
	// 		$header= $this->input->request_headers();
	// 		try
	// 		{	
	// 			$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
	// 			$page = $this->input->get('page');
	// 			$perPage = $this->input->get('per_page');
	// 			$section = $this->input->get('section');
	// 			$class = $this->input->get('class');
	// 			$date = $this->input->get('date');
	// 			$issue = $this->input->get('issue');
	// 			$return = $this->input->get('return');
	// 			$dateObject = new DateTime($date);

	// 			$formattedDate = $dateObject->format('jS F Y');
	// 			if($jwtData['role'] == 'school')
	// 			{
	// 				$staffID = '';
	// 				$branchID = $jwtData['ID'];
	// 			}else{
	// 				$staffID = $jwtData['ID'];
	// 				$branchID = $jwtData['branchID'];
	// 			}
	// 			$ID = $this->Library_model->getstudent($section,$class,$branchID);
	// 			$studentID =array();
	// 			foreach($ID as $key =>$val)
	// 			{
	// 				array_push($studentID,$val['id']);
	// 			}
	// 			$totalRows = $this->Library_model->gettotalrowsoflibrary($studentID,$date,$branchID,$issue,$return);
	// 			if($totalRows > $perPage ){
	// 				$totalPages = ceil($totalRows / $perPage);
	// 			}else{
	// 				$totalPages =1;
	// 			}
	// 			if ($totalRows == 0) {
	// 				$arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
	// 			} else {
	// 				if ($page <= 0 || $page > $totalPages) {
	// 					$arr = array(
	// 						'Status' => "Failed",
	// 						'data' => [],
	// 						'msg' => "Invalid page number."
	// 					);
	// 				} else{ 
	// 						$offset = ($page - 1) * $perPage;
	// 						$totalbook = $this->Library_model->getrowsoflibrary($studentID,$date,$branchID,$issue,$return,$offset,$perPage);
	// 						http_response_code('200');
	// 						$arr = array('Status' => "Success","data" => $totalbook,'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows));
	// 						echo json_encode($arr);exit;
	// 				}
	// 			}	
	// 		}
	// 		catch (Exception $e){
	// 		http_response_code('401');
	// 		echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
	// 		}
	// 		echo json_encode($arr);
	// 	}
	// }
		public function stock_report()
		{
			// $method = $this->input->server('REQUEST_METHOD');
			// if ($method != 'GET') {
			// 	echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
			// } else {
			// 	$header= $this->input->request_headers();
			// 	try
			// 	{
			// 		$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
			// 		if($jwtData['role'] == 'school')
			// 		{
			// 			$branchID = $jwtData['ID'];
			// 		}else{
			// 			$branchID = $jwtData['branchID'];
			// 		}
			       $branchID=32;
					$product_id='';//$this->input->get('product_id');
					$from_date='2025-12-26';//$this->input->get('from_date');
					$to_date='2025-12-27';//$this->input->get('to_date');
						$stock_report=$this->Store_model->getStockLedgerReport($branchID,$product_id,$from_date,$to_date);
						if($stock_report){
							http_response_code('200');
							$arr = array('Status' => "Success","data"=>$stock_report);
							echo json_encode($arr);
						}else{
							http_response_code('401');
							echo json_encode(array( "status" => false, "message" => "No stock report found."));exit;
						}
					

				// }
				// catch (Exception $e){
				// 	http_response_code('401');
				// 		echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				// }
			//}
		}
}
?>
