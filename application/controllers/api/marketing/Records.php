<?php 
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
    require APPPATH . '/libraries/CreatorJwt.php';
    class Records extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
			$this->load->model('Marketing_model');
			$this->load->model('Common_model');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

        }
       public function index()
       {
         $method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header= $this->input->request_headers();
				try
				{
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$branchID = $jwtData['branchID'];
					$staff_id = $jwtData['ID'];
					if($staff_id == '11' || $jwtData['role_type'] == 'marketing_person'){
						$params   = json_decode(file_get_contents('php://input'), true);
						if (empty($params['student_name'])) {
						$arr = array('status' => 400, 'message' => 'Please enter Student Name');
						}
						elseif(empty($params['student_phone']||$params['parent_number'])){
							$arr = array('status' => 400, 'message' => 'Please enter Phone number Atleast one');
						}
						elseif(empty($params['parent_name'])){
							$arr = array('status' => 400, 'message' => 'Please enter Parent name');
						}
						else{
							$arr = array('status' => 400, 'message' => 'please enter password');
							$student_data= array(
							'student_name'=> $params['student_name'],
							'student_phone'=> $params['student_phone'],
							'parent_name'=> $params['parent_name'],
							'parent_number'=> $params['parent_number'],
							'parent_occupation'=> $params['parent_occupation'],
							'Class_id'=> $params['Class_id'],
							'traget_id'=> $params['traget_id'],
							'pre_attempt'=> $params['pre_attempt'],
							'fk_branchId'=> $branchID,
							'fk_staff_id'=> $staff_id,
							'Note'=> $params['Note'],
							'Status'=>'new_record',
							'traget_id'=> $params['traget_id'],
							);
							if($this->Common_model->data_insert('student_leads',$student_data))
							{ 
								http_response_code('200');
								$arr = array('Status' => "Success",'msg' => 'Records Saved');
							}else{
								http_response_code('200');
								$arr = array('Status' => "failed",'msg' => 'Ohh! something Went Wrong Please Try Again');
							}
						}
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
				echo json_encode($arr);
			}
       }

	   public function importleadsData()
	   {
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header= $this->input->request_headers();
				try{	
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
					if($staffID == '11' || $jwtData['role_type'] == 'marketing_person'){
						$params = $this->input->post();
						if (isset($_FILES["file"]) && !empty($_FILES['file']['name'])) {
							$ext = pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION);
							if ($ext == 'csv') {
								$file = $_FILES['file']['tmp_name'];
								$this->load->library('CSVReader');
								$result = $this->csvreader->parse_file($file);
								// echo "<pre>";
								// print_r($result);exit;
								$validationPassed = true;
								foreach ($result as $key => $val) {
									if (empty($val['student_name']) || empty($val['parent_number']) || empty($val['student_phone']) || empty($val['parent_name']) ) {
										$validationPassed = false;
										break;
									}
								}
								if ($validationPassed) {
									if (!empty($result)) {
										foreach($result as $key=>$val)
										{	
											$topics_Data=array(
												'student_name'=> $val['student_name'],
												'student_phone'=> $val['student_phone'],
												'parent_name'=> $val['parent_name'],
												'parent_number'=> $val['parent_number'],
												'parent_occupation'=> $val['parent_occupation'],
												'Class_id'=> $val['Class_id'],
												'traget_id'=> $val['traget_id'],
												'pre_attempt'=> $val['pre_attempt'],
												'fk_branchId'=> $branchID,
												'fk_staff_id'=> $staff_id,
												'Note'=> $val['Note'],
												'Status'=>'new_record',
											);
											//print_r($arr_new);exit;
											if($data=$this->Common_model->data_insert('student_leads',$topics_Data))
											{
												http_response_code('200');
												$arr = array(
													'Status' => "Success",
													'data' => $data,
													"msg" => "Leads added Successfully"
												);
											}else{
												http_response_code('500');
												$arr = array('Status' => "Failed",'data' => [],"msg" => "Sorry, please try again");
											}
										}
									} else {
										http_response_code('500');
										$arr = array('Status' => "Failed",'data' => [],"msg" => "please enter all field");
									}
								} else {
									http_response_code('500');
									$arr = array(
										'Status' => "Failed",
										'data' => [],
										"msg" => "All mandatory Fileds are requireds"
									);
								}
							} else {
								http_response_code('500');
								$arr = array('Status' => "Failed",'data' => [],"msg" => "please upload a csv file");
							}
						}else{
							http_response_code('500');
								$arr = array('Status' => "Failed",'data' => [],"msg" => "please choose a file");
						}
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
				echo json_encode($arr);
			}
		}

		public function targetExamdropdown()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header= $this->input->request_headers();
				try{
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$branchID = $jwtData['branchID'];
					if($jwtData['ID'] == '11' || $jwtData['role_type'] == 'marketing_person'){
						if($data = $this->Marketing_model->targetExamdropdown($branchID))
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
