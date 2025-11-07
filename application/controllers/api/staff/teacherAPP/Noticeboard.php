<?php 
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
if (!defined('BASEPATH')) exit('No direct script access allowed');
    require APPPATH . '/libraries/CreatorJwt.php';
 
    class Noticeboard extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
           // header('Content-Type: application/json'); 
            //date_default_timezone_set("Asia/Kolkata");
			$this->load->model('Notification_model');
			$this->load->model('Common_model');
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
				try{
					$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);	
					$staff_ID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
					//echo $branchID;exit;
					$page = $this->input->get('page');
					$perPage = $this->input->get('per_page'); 
					$totalRows = $this->Notification_model->getStaffnoticelist($branchID);
					if($totalRows > $perPage ){
						$totalPages = ceil($totalRows / $perPage);
					}else{
						$totalPages =1;
					}
					if ($totalRows == 0) {
						$arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
					} else {
						if ($page <= 0 || $page > $totalPages) {
							$arr = array(
								'Status' => "Failed",
								'data' => [],
								'msg' => "Invalid page number."
							);
						} else {
							$offset = ($page - 1) * $perPage;
							$header = $this->input->request_headers();
							if($data = $this->Notification_model->getStaffnoticelist($branchID,$offset,$perPage)){	
								http_response_code('200');
								$arr = array(
									'Status' => "Success",
									'data' => $data,
									'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
								);
							} else {
								$arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
							}
						}
					}
				}
				catch (Exception $e)
				{
					http_response_code('401');
					echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
			}
			echo json_encode($arr);exit;
		}
	}
?>
