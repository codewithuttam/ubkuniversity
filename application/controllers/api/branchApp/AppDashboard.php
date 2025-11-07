<?php 
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
    require APPPATH . '/libraries/CreatorJwt.php';
 
    class AppDashboard extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
			$this->load->model('Dashboard_model');
			$this->load->helper('Main_helper');
			$this->load->model('Common_model');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

        }

		public function index()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header= $this->input->request_headers();
				try{
					$data = array();	
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if($jwtData['role'] == 'school')
					{
						$branchID = $jwtData['ID'];
						$active_session = $jwtData['active_session'];
						$data['student'] = $this->Dashboard_model->gettotalstudent($branchID,$active_session);
						$data['staff'] = $this->Dashboard_model->gettotalstaff($branchID);
						$data['student_present'] = $this->Dashboard_model->todayattendenceCount($branchID);
						$data['teacher_present'] = $this->Dashboard_model->teacherAttendanceCount($branchID,$teacher = 3);
						$data['perday_income'] = $this->Dashboard_model->gettodayincome($branchID);
						$data['perday_expense'] = $this->Dashboard_model->gettodayexpense($branchID);
						$data['monthly_income'] = $this->Dashboard_model->getmonthlyincome($branchID);
						$data['monthly_expense'] = $this->Dashboard_model->getmonthlyexpense($branchID);
						$data['staff_present'] = $this->Dashboard_model->teacherAttendanceCount($branchID);
						http_response_code('200');
					
							$arr = array('Status' => "Success", 'data' =>$data);
					}else{
							$arr = array('Status' => "Failed","msg" => "Try to Unauthorized Access");
					}
					echo json_encode($arr);
					exit;
				}
				catch (Exception $e){
					http_response_code('401');
					echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
				
			}
		}

		public function incomeVSexpenseBarChartforBranch()
		{

			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
			} else {
				try
				{
					$header= $this->input->request_headers();
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if($jwtData['role'] == 'school')
					{
						$branch_id = $jwtData['ID'];
						$totalIncome = $this->Dashboard_model->getIncomeAndFeeCollectionForBranch($branch_id);
						$totalExpense = $this->Dashboard_model->getExpenseForBranch($branch_id);
						$mergedData = [];
						foreach ($totalIncome as $item) {
							$month = $item['month'];
							$mergedData[$month] = ['month' => $month, 'issue_books' => $item['issue_books'], 'return_books' => "0"];
						}

						foreach ($totalExpense as $item) {
							$month = $item['month'];
							if (isset($mergedData[$month])) {
								$mergedData[$month]['return_books'] = $item['return_books'];
							} else {
								$mergedData[$month] = ['month' => $month, 'issue_books' => "0" ,'return_books' => $item['return_books']];
							}
						}
						$mergedData = array_values($mergedData);
						if($mergedData)
						{
							$graphData= genratevsgraphApp($mergedData,'Income','Expense');
							//$final_out= $graphData.flat();
							$arr = array('Status' => "Success", 'data' =>$graphData);
							//echo json_encode(array('status'=>'','data'=>$graphData));exit;
						} 
						else {
							$arr = array( "labels" => [], "datasets" => []);
						}
					}else{
						$arr = array('Status' => "Failed","msg" => "Try to Unauthorized Access");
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

		public function  paymentreceivePiechart()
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
						$branch_id = $jwtData['ID'];
						$academy_session_id = $this->input->get('session_id');
						// echo $academy_session_id;exit;
						if($admission_report = $this->Dashboard_model->getpaymentreceivePiechartforAdmin($branch_id,$academy_session_id))
						{
							// print_r($admission_report);exit;
							if(count($admission_report)>0)
							{	
								$labels = array_column($admission_report, 'payment_mode');
								$values = array_column($admission_report, 'total_amount');
								$data = array_combine($labels, $values);
								//print_r($data);exit;
								$colors = ['#8704E4', '#FF7F50', '#36C7BB', '#88FF00','#7a5a2f','#2bdeec'];

								$donutChart= genratePieChartforadminApp($data,$colors);
								http_response_code('200');

								$arr = array( "Status" => "Success","data" => $donutChart);
								echo json_encode($arr);exit;
							}else{
								http_response_code('200');
								$arr = array( "labels" => [], "datasets" => []);
							}
						}else{
							http_response_code('200');
							$arr = array( "labels" => [], "datasets" => []);
						}
						// print_r($admission_report);exit;
						echo json_encode($arr);
					}else{
						$arr = array('Status' => "Failed","msg" => "Try to Unauthorized Access");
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
