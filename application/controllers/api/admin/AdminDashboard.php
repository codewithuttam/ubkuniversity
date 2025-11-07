<?php 
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
    require APPPATH . '/libraries/CreatorJwt.php';
    class AdminDashboard extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('Report_model');
            $this->load->model('Common_model');
			$this->load->model('AdminDashboard_model');
			 $this->load->helper('main_helper');
			 $this->load->helper('fees_helper');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        }
        public function  incomeExpenseDonutchartforAdmin()
        {
            $method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
			} else {
				$header= $this->input->request_headers();
				try
				{	
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					//echo json_encode($jwtData);exit;
					$adminID = $jwtData['ID'];
                    if($jwtData['role'] == 'admin')
					{
						$academy_session_id = $this->input->get('session_id');
						$expenseAmount = $this->Report_model->getincomeexpenseDonutChart($adminID);
						$incomeAmount = $this->Report_model->getincomeDonutChart($adminID);
						$admission_report = [
							[
								"Income" => $incomeAmount['Income'],
								"Expense" => $expenseAmount['Expense'],
							],
						];
						if(count($admission_report)>0)
						{	
							$donutChart= genratedonatforadmin($admission_report,array('rgba(255, 99, 132, 1)','rgba(54, 162, 235, 1)'));
							http_response_code('200');
							echo json_encode($donutChart);exit;
						}else{
							http_response_code('200');
							$arr = array('Status' => "Failed","data"=>[]);
						}
						echo json_encode($arr);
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

		public function  attendenceDountChartforAdmin()
        {
            $method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
			} else {
				$header= $this->input->request_headers();
				try
				{	
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					//echo json_encode($jwtData);exit;
					$adminID = $jwtData['ID'];
                    if($jwtData['role'] == 'admin')
					{
						$academy_session_id = $this->input->get('session_id');
						$admission_report = $this->Report_model->getstudentAttendenceforDonutChart($adminID);
						if(count($admission_report)>0)
						{	
							$piechartdata= genratedonatforadmin($admission_report,array('rgba(255, 99, 132, 1)','rgba(54, 162, 235, 1)'));
							echo json_encode($piechartdata);exit;
						}else{
							http_response_code('200');
							$arr = array('Status' => "Failed","data"=>[]);
						}
						echo json_encode($arr);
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

		public function  incomePiechartforAdmin()
        {
            $method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
			} else {
				$header= $this->input->request_headers();
				try
				{	
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					//echo json_encode($jwtData);exit;
					$adminID = $jwtData['ID'];
                    if($jwtData['role'] == 'Admin')
					{
						$academy_session_id = $this->input->get('session_id');
						$admission_report = $this->AdminDashboard_model->getincomePiechart($adminID);
						//print_r($admission_report);exit;
						if(count($admission_report)>0)
						{	
							$labels = array_column($admission_report, 'income_category');
							$values = array_column($admission_report, 'total_amount');
							$data = array_combine($labels, $values);
							// print_r($data);exit;
							
							$colors = ['#8704E4', '#FF7F50', '#36C7BB', '#88FF00'];

							$donutChart= genratePieChartforadmin($data,$colors);
							echo json_encode($donutChart);exit;
						}else{
							http_response_code('200');
							$arr = array('Status' => "Failed","data"=>[]);
						}
						echo json_encode($arr);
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

		public function  expensePiechartforAdmin()
        {
            $method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
			} else {
				$header= $this->input->request_headers();
				try
				{	
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					//echo json_encode($jwtData);exit;
					$adminID = $jwtData['ID'];
                    if($jwtData['role'] == 'admin')
					{
						$academy_session_id = $this->input->get('session_id');
						$admission_report = $this->AdminDashboard_model->getexpensePiechart($adminID);
						//print_r($admission_report);exit;
						if(count($admission_report)>0)
						{	
							$labels = array_column($admission_report, 'exp_category');
							$values = array_column($admission_report, 'total_amount');
							$data = array_combine($labels, $values);
							// print_r($data);exit;
							$colors = ['#8704E4', '#FF7F50', '#36C7BB', '#88FF00'];

							$donutChart= genratePieChartforadmin($data,$colors);
							echo json_encode($donutChart);exit;
						}else{
							http_response_code('200');
							$arr = array('Status' => "Failed","data"=>[]);
						}
						echo json_encode($arr);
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

		public function getSalarybarchartforAdmin()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
			} else {
				$header= $this->input->request_headers();
				try
				{	
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$adminID = $jwtData['ID'];
                    if($jwtData['role'] == 'admin')
					{
						$academy_session_id = $this->input->get('session_id');
						$admission_report = $this->AdminDashboard_model->getsalarybarchart($adminID);
						//print_r($admission_report);exit;
						if(count($admission_report)>0)
						{	
							$graphData= genrateBarChart($admission_report,"Salary");
							$arr = array('Status' => "Success",'data' => $graphData);
						}else{
							http_response_code('200');
							$arr = array('Status' => "Failed","data"=>[]);
						}
						echo json_encode($arr);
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
    }
    ?>
