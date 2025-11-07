<?php 
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
    require APPPATH . '/libraries/CreatorJwt.php';
    class PayRoleReport extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
             $this->load->model('Payroll_model');
			 $this->load->model('Staff_model');
			 $this->load->helper('main_helper');
			 $this->load->helper('fees_helper');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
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
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if($jwtData['role'] == 'school')
					{
						$staffID = '';
						$branchID = $jwtData['ID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$academy_session_id = $this->input->get("session_id");
					$role_id= $this->input->get("role_id");
					$staff_id= $this->input->get("staff_id");
					$duration= $this->input->get("duration");
					$session_start =$duration[0];
					$session_end =$duration[1];
					if($staff_data=$this->Staff_model->getAllstaffData($staff_id,$role_id,$branchID))
					{
						$i = 1;
						foreach ($staff_data as $key => $staffdata) {
							$session_start_date = $session_start;
							$joiningdate = $staffdata['date_of_joining'];
							if ($joiningdate > $session_start_date) {
								$session_start_date = $joiningdate;
							}
							$staff_data[$key]['index'] = $i;
							$get_paid = $this->Payroll_model->staffpayrolepaid_report($session_start_date, $session_end, $staffdata['staff_id']);
							$get_due = $this->Payroll_model->staffpayroledue_report($session_start_date, $session_end, $staffdata['staff_id']);
	
							if ($get_paid) {
								$staff_data[$key]["paid"] = $get_paid;
							} else {
								$staff_data[$key]["paid"] = [];
							}
	
							if ($get_due) {
								$staff_data[$key]["due"] = $get_due;
							} else {
								$staff_data[$key]["due"] = [];
							}
	
							$i++;
							http_response_code('200');
							$arr = array('Status' => "Success","data"=>$staff_data);
						}
					}else{
						http_response_code('200');
						$arr = array('Status' => "Failed","data"=>[]);
					}
					
				echo json_encode($arr);exit;
				}
				catch (Exception $e){
					http_response_code('401');
					echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
			}
		}
	}

?>
