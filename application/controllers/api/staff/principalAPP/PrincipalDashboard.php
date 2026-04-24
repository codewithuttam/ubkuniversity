<?php 
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
    require APPPATH . '/libraries/CreatorJwt.php';
 
    class PrincipalDashboard extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
           // header('Content-Type: application/json'); 
            //date_default_timezone_set("Asia/Kolkata");
            $this->load->model('Dashboard_model');
            $this->load->helper('Main_helper');
            $this->load->model('Common_model');
            $this->load->model('Staff_model');
            $this->load->model('Store_model');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, authorization, X-Requested-With');

        }

        public function index()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try{
                    $data = array();    
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    //echo json_encode($jwtData); exit;
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $active_session = $jwtData['active_session'];
                    $data['student'] = $this->Dashboard_model->gettotalstudent($branchID,$active_session);
                    $data['staff'] = $this->Dashboard_model->gettotalstaff($branchID);
                    $data['student_present'] = $this->Dashboard_model->todayattendenceCount($branchID);
                    $data['teacher_present'] = $this->Dashboard_model->teacherAttendanceCount($branchID,$teacher = 3);
                    $data['staff_present'] = $this->Dashboard_model->teacherAttendanceCount($branchID);
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $data);
                    //echo json_encode($arr);
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }

        public function incomeVSexpenseBarChartforBranch()
        {

            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                try
                {
                    $header= $this->input->request_headers();
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    // echo $jwtData['role'];exit;
                    // echo "<pre>";
                    // print_r($jwtData);exit;
                    if($jwtData['role'] == 'principal')
                    {
                        $ID = $jwtData['ID'];
                        $branch_id = $jwtData['branchID'];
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

        public function getPrinipalProfile()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    $staff_id = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    if($data = $this->Staff_model->getstaffdetails1($staff_id,$branchID))
                    {
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $data,);
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                    }
                    echo json_encode($arr);exit;
                }
                catch (Exception $e)
                {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
            }
        }
        public function list_product()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $params   = json_decode(file_get_contents('php://input'), true);
                $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    //$staff_id = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    if($data = $this->Store_model->list_product($branchID))
                    {
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $data);
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                    }
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }
        public function approve_product()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $params   = json_decode(file_get_contents('php://input'), true);
                $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    //$staff_id = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    //print_r($params);exit;
                    //echo json_encode($params);exit;
                    if($this->Store_model->approve_product($params))
                    {
                        http_response_code('200');
                        $arr = array('Status' => "Success",'msg' => "Product approved successfully.");
                    } else {
                        $arr = array('Status' => "Failed",'msg' => NO_DATA_FOUND);
                    }
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }
    }
?>
