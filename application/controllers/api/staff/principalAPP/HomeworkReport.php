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
 
    class HomeworkReport extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('Common_model');
            $this->load->model('Attendace_model');
            $this->load->model('Staff_model');
            $this->load->model('Homework_model');
            $this->load->helper('Main_helper');
        }
        public function index()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try{
                        $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                        $month = $this->input->get('month');
                        $year = $this->input->get('year');
                        $staffID = $this->input->get('staffID');
                    

                       if($class_count = $this->Homework_model->getHomeWorkCount($branchID,$month,$year,$staffID))
                       {
                         http_response_code('200');
                         $arr = array('Status' => "Success",'data' => $class_count);
                       }else{
                             $arr = array('Status' => "Success",'data' => [],'msg'=>NO_HOMWORK_FOUND);
                        }
                    }
                    catch (Exception $e)
                    {
                        http_response_code('401');
                        echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                    }
            }
            echo json_encode($arr);
        }
        public function daily()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try{
                        $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                        $homeworkdate = $this->input->get('homeworkdate');
                        $staffID = $this->input->get('staffID');
                       if($class_count = $this->Homework_model->getHomeWorkCountDaily($branchID,$homeworkdate,$staffID))
                       {
                         http_response_code('200');
                         $arr = array('Status' => "Success",'data' => $class_count);
                       }else{
                             $arr = array('Status' => "Success",'data' => [],'msg'=>NO_HOMWORK_FOUND);
                        }
                    }
                    catch (Exception $e)
                    {
                        http_response_code('401');
                        echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                    }
            }
            echo json_encode($arr);
        }
        public function homeworklistmontly()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try{
                        $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                        $class_id = $this->input->get('class_id');
                        $session_id = $this->input->get('session_id');
                        $staffID = $this->input->get('staffID');
                        $month = $this->input->get('month');
                        $year = $this->input->get('year');
                        $years_month=$year.'-'.$month;
                       if($class_count = $this->Homework_model->homeworklistmontly($branchID,$class_id,$session_id,$staffID,$years_month))
                       {
                         http_response_code('200');
                         $arr = array('Status' => "Success",'data' => $class_count);
                       }else{
                             $arr = array('Status' => "Success",'data' => [],'msg'=>NO_HOMWORK_FOUND);
                        }
                    }
                    catch (Exception $e)
                    {
                        http_response_code('401');
                        echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                    }
            }
            echo json_encode($arr);
        }
        public function homeworklistDaily()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try{
                        $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);    
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                        $class_id = $this->input->get('class_id');
                        $session_id = $this->input->get('session_id');
                        $staffID = $this->input->get('staffID');
                        $homework_date=$this->input->get('homework_date');
                       if($class_count = $this->Homework_model->homeworklistDaily($branchID,$class_id,$session_id,$staffID,$homework_date))
                       {
                         http_response_code('200');
                         $arr = array('Status' => "Success",'data' => $class_count);
                       }else{
                             $arr = array('Status' => "Success",'data' => [],'msg'=>NO_HOMWORK_FOUND);
                        }
                    }
                    catch (Exception $e)
                    {
                        http_response_code('401');
                        echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                    }
            }
            echo json_encode($arr);
        }
        public function employee_list()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
            try{
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $branchID = $jwtData['branchID'];
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                $totalRows = $this->Common_model->getstaffteacher($branchID); 
                $totalPages = ceil($totalRows / $perPage);
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => INVALID_PAGE_NUMBER
                        );
                    } else {
                        $offset = ($page - 1) * $perPage;
                         $roleID=3;
                        $header = $this->input->request_headers();
                        if($data = $this->Staff_model->stafflistteacher($branchID,$offset,$perPage,$roleID)){    
                                http_response_code('200');
                                $arr = array(
                                    'Status' => "Success",
                                    'data' => $data,
                                    'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
                                );
                            } else {
                                $arr = array(
                                    'Status' => "Failed",
                                    'data' => [],
                                    'msg' => NO_DATA_FOUND
                                );
                            }
                            echo json_encode($arr);exit;
                    }
                } 
            
            }catch (Exception $e)
                {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
          }
        }
}

