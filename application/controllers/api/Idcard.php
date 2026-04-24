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
    class Idcard extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('Common_model');
            $this->load->model('Branch_model');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

        }
       public function index()
       {
           $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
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
                    $class_id=$this->input->get('class_id');
                    $section_id=$this->input->get('section_id');
                   if($data= $this->Common_model->fetch_all_table_new('id_card',array('class'=>$class_id,'section'=>$section_id,'school_id'=>$branchID,'status' => 'active'))) 
                    {
                        http_response_code('200');
                        $arr= array('Status'=>"Success",'data'=>$data);
                        }else{
                        $arr= array('Status'=>"Failed",'data'=>[]);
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
        public function Login()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $params   = $this->input->post();
                $email =$params['email'];
                $password =$params['password'];
                if (empty($email)) {
                    $arr = array('status' => 400, 'message' => 'please enter email');
                }elseif(empty($password)){
                    $arr = array('status' => 400, 'message' => 'please enter password');
                }else{ 

                    if ($data = $this->Branch_model->BranchLogin($email)) {
                        $storedHashedPassword = $data[0]['password'];
                        $branchID = $data[0]['branch_id'];
                        if (password_verify($password, $storedHashedPassword)) {
                            
                            $tokenData['ID'] = $branchID;
                            $tokenData['branchID'] = $branchID;
                            $tokenData['session'] = $branchID;
                            $tokenData['uniqueId'] = $email;
                             $tokenData['role'] = 'school';
                            $tokenData['timeStamp'] = Date('Y-m-d h:i:s');
                            $jwtToken = $this->objOfJwt->GenerateToken($tokenData);
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'authToken' => $jwtToken,
                                "msg" => "Login Successful"
                            );
                        } else {
    
                            $arr = array(
                                'Status' => "Failed",
                                
                            );
                        }
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            
                        );
                    }
                }
                echo json_encode($arr);
            }
        }
        public function addidcard()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                    $header= $this->input->request_headers();
                    //echo json_encode($header);exit;
                try
                {    
                     $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    // print_r($jwtData);exit;
                        $branchID = $jwtData['branchID'];
                        $idcard= array(
                            'studentName'=>$this->input->post('studentName'),
                            'rollNumber'=>$this->input->post('rollNumber'),
                            'section'=>$this->input->post('section'),
                            'class'=>$this->input->post('class'),
                            'bloodGroup'=>$this->input->post('bloodGroup'),
                            'student_image'=>$this->input->post('student_image'),
                            'g_phone'=>$this->input->post('g_phone'),
                            'age'=>$this->input->post('age'),
                            'dob'=>$this->input->post('dob'),
                            'address'=>$this->input->post('address'),
                            'school_id'=>$branchID,
                            'father_name'=>$this->input->post('father_name'),
                            'admission_no'=>$this->input->post('admission_number'),
                            'mothers_name'=>$this->input->post('mother_name'),
                            'otherphone'=>$this->input->post('otherphone'),
                        );
                        if($this->Common_model->data_insert('id_card',$idcard))  
                        {
                            $arr = array('Status' => "Success");
                        }else{
                            $arr = array('Status' => "failed");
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
        public function editidcard()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try
                {    
                     $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                     $branchID = $jwtData['branchID'];
                     $id=$this->input->post('id');
                     $idcard= array(
                            'studentName'=>$this->input->post('studentName'),
                            'rollNumber'=>$this->input->post('rollNumber'),
                            'section'=>$this->input->post('section'),
                            'class'=>$this->input->post('class'),
                            'bloodGroup'=>$this->input->post('bloodGroup'),
                            'student_image'=>$this->input->post('student_image'),
                            'g_phone'=>$this->input->post('g_phone'),
                            'age'=>$this->input->post('age'),
                            'dob'=>$this->input->post('dob'),
                            'address'=>$this->input->post('address'),
                            'school_id'=>$branchID,
                            'father_name'=>$this->input->post('father_name'),
                            'admission_no'=>$this->input->post('admission_number'),
                            'mothers_name'=>$this->input->post('mother_name'),
                            'otherphone'=>$this->input->post('otherphone'),
                        );
                        if($this->Common_model->data_update('id_card',$idcard,array('id'=>$id)))  
                        {
                            $arr = array('Status' => "Success");
                        }else{
                            $arr = array('Status' => "failed");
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
        public function getIdcardDetails()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                    $header= $this->input->request_headers();
                try
                {    
                     $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                     $branchID = $jwtData['branchID'];
                     $id=$this->input->get('id');
                
                        if($data=$this->Common_model->fetch_all_table_new('id_card',array('id'=>$id,'school_id'=>$branchID)))  
                        {
                            $arr = array('Status' => "Success",'data'=>$data);
                        }else{
                            $arr = array('Status' => "failed");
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
}
?>
