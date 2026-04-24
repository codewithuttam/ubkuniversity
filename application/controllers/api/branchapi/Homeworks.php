<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require_once APPPATH . '/libraries/CreatorJwt.php';
class Homeworks extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Homework_model');
        $this->load->model('Common_model');
        $this->load->model('Notification_model');
        $this->load->helper('notification_helper');
    }
    public function addHomework()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
        } else {
            $header= $this->input->request_headers();
            try{
                $params   = $this->input->post();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($jwtData['role'] == 'school')
                {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                }else{
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if (empty($params['class_id']) || empty($params['section_id']) || empty($params['sub_id']) || empty($params['description'])) {
                    $arr = array('Status' => "Success",'data' => [],"msg" => REQUIRED_FIELD);
                }else{
                    $data = array(
                        'title' => $params['title'],
                        'class_id' => $params['class_id'],
                        'section_id' => $params['section_id'],
                        'subject_id' => $params['sub_id'],
                        'submit_date' => $params['submission_date'],
                        'homework_date' => $params['homew_date'],
                        'staff_id' => $staffID,
                        'description' => $params['description'],
                        'created_by' =>$branchID,
                        'create_date' =>date('Y-m-d'),
                        'document' =>$params['file'],
                    );
                    if ($result = $this->Common_model->data_insert('homework', $data)) {
                        $push_notification_data = [];
                        $class_id=$params['class_id'];
                        $section_ids= $params['section_id'];
                        $title=$params['title'];
                        $message=$params['description'];
                        $student_token= $this->Notification_model->getpushNotificationBydeviceTokenByClassSection($branchID,$class_id,[$section_ids]);
                        if(count($student_token)>0)
                        {
                            $push_notification_data = pushnotificationCommunicationNew($title, $message, $student_token, 'HomeWork', $branchID);
                        }

                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $result,"msg" => "Homework added Successfully",'notification_data' => $push_notification_data);
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                    }
                }
                echo json_encode($arr);
            }
            catch (Exception $e)
            {
            http_response_code('401');
            echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
            }
        }
    }

    public function updateHomework()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
        } else {
        $params   = $this->input->post();
        $header= $this->input->request_headers();
        if (empty($params['class_id']) || empty($params['section_id']) || empty($params['sub_id']) || empty($params['description'])) {
            $arr = array('Status' => "Success",'data' => [],"msg" => REQUIRED_FIELD);
        }else{
            try{
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($jwtData['role'] == 'school')
                {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                }else{
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $data = array(
                    'title' => $params['title'],

                    'class_id' => $params['class_id'],
                    'section_id' => $params['section_id'],
                    'subject_id' => $params['sub_id'],
                    'submit_date' => $params['submission_date'],
                    'homework_date' => $params['homew_date'],
                    'staff_id' => $staffID,
                    'description' => $params['description'],
                    'created_by' =>$branchID,
                    'document' =>$params['file'],
                    'batch_id' =>$params['batch_id'],    
                );
                
                if ($result = $this->Common_model->data_update('homework',$data,array('id'=>$params['id']))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $result,"msg" => "Homework added Successfully");
                } else {
                    $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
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
    }

    public function showHomeWork()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
        } else {
            $header= $this->input->request_headers();
            try{
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($jwtData['role'] == 'school')
                {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }else{
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                    $id= $this->input->get('id');  
                if ($result = $this->Common_model->fetch_all_table_new('homework',array('id'=>$id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $result,"msg" => "Homework added Successfully");
                } else {
                    $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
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
    public function deleteHomework($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
                $header= $this->input->request_headers();
            try{
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($jwtData['role'] == 'school')
                {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }else{
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($result = $this->Common_model->data_remove('homework',array('id'=>$id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $result,"msg" => "Homework Deleted Successfully");
                } else {
                    $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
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

    public function gethomeworklistByClassSection()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            try{
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                
                if($jwtData['role'] == 'school')
                {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                }else{
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                $class_id=$this->input->get('class_id');
                $section_id=$this->input->get('section_id');
                $subject_id=$this->input->get('subject_id');
                $totalRows = $this->Homework_model->fetchhomeworktablecountforstaff($staffID,$branchID,$class_id,$section_id,$subject_id); 
                if($totalRows > $perPage ){
                    $totalPages = ceil($totalRows / $perPage);
                }else{
                    $totalPages =1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => INVALID_PAGE_NUMBER
                        );
                    } else{ 
                        $offset = ($page - 1) * $perPage; 
                        if($data = $this->Homework_model->fetchhomeworktablecountforstaff($staffID,$branchID,$class_id,$section_id,$subject_id,$perPage,$offset))
                        {    
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
                            );
                        } else {
                            http_response_code('400');
                            $arr = array(
                                'Status' => "Failed",
                                'data' => [],
                                'msg' => NO_DATA_FOUND
                            );
                        } 
                    }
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
    public function gethomeworklistByClassSectionBranch()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            try{
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                
                if($jwtData['role'] == 'school')
                {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                }else{
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                $class_id=$this->input->get('class_id');
                $section_id=$this->input->get('section_id');
                $subject_id=$this->input->get('subject_id');
                $date=$this->input->get('date');

                $totalRows = $this->Homework_model->gethomeworklistByClassSectionBranchRow($staffID,$branchID,$class_id,$section_id,$subject_id,$date); 
                if($totalRows > $perPage ){
                    $totalPages = ceil($totalRows / $perPage);
                }else{
                    $totalPages =1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => INVALID_PAGE_NUMBER
                        );
                    } else{ 
                        $offset = ($page - 1) * $perPage; 
                        if($data = $this->Homework_model->gethomeworklistByClassSectionBranch($staffID,$branchID,$class_id,$section_id,$subject_id,$perPage,$offset,$date))
                        {    
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
                            );
                        } else {
                            http_response_code('400');
                            $arr = array(
                                'Status' => "Failed",
                                'data' => [],
                                'msg' => NO_DATA_FOUND
                            );
                        } 
                    }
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
    public function studentsubmissionList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
        } else {
            $header= $this->input->request_headers();
            try{
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($jwtData['role'] == 'school')
                {
                    $staffID = '';
                    $branchID = $jwtData['branchID'];
                }else{
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                    $id = $this->input->get('homework_id');  
                if ($result = $this->Homework_model->getStudentlistWhosubmitted($id)) {
                    if(is_array($result) || isset($result))
                    {
                        foreach($result as $key => $value)
                        {
                            
                            if ($submittedhomework = $this->Homework_model->getStudenthomeworklistWhosubmitted($value['id'])) {
                                $result [$key]["submitted_homework"]= $submittedhomework;
                            }else{
                                $result [$key]["submitted_homework"]= '';
                            }
                            
                        }
                    }
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $result,"msg" => "Student List");
                } else {
                    $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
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
    public function uploadhomework()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            if($_FILES['file']['name']!=''){
                if(!is_dir('uploads/student/homework/')) {
                    mkdir('uploads/student/homework/',0777);
                }
                $time=time();
                $config['upload_path'] = 'uploads/student/homework/';
                $config['file_name'] = $time.$_FILES['file']['name'];
                $uploadfile=$config['file_name'];
                $config['allowed_types'] = 'gif|jpg|png|bmp|jpeg|pdf|DOC';
                $config['image_library'] = 'gd2';
                $config['overwrite'] = TRUE;
                $config['encrypt_name'] = FALSE;
                $config['remove_spaces'] = FALSE;
                $this->load->library('upload',$config);
                if ( ! is_dir($config['upload_path']) ) {
                    mkdir($config['upload_path'],0777);
                }
                if ( ! $this->upload->do_upload('file'))
                {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => $this->upload->display_errors()
                    );
                    echo json_encode($arr);exit;
                } else {
                    $this->upload->initialize($config);
                    $source_image=realpath('uploads/student/homework/'.$uploadfile);
                    $config['image_library']   = 'gd2';
                    $config['source_image']    = $source_image;
                    $config['create_thumb']    = true;
                    $config['maintain_ratio']  = false;
                    $config['new_image']       =    'uploads/student/homework/'.$time.$_FILES['file']['name'];
                    $config['thumb_marker']    = '';
                    //$product_small_image=thumb_'.$time."_".$_FILES['small_image']['name'];
                    }
                    $arr = array(
                        'Status' => "Success",
                        'data' => $uploadfile,
                        "msg" => "photo added successfully"
                    );
            }else{
                $arr = array(
                    'Status' => "Success",
                    'data' => [],
                    "msg" => "something is wrong"
                );
            }
            echo json_encode($arr);
        }
    }

    public function givemarkstoHomework()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
        } else {
            $header= $this->input->request_headers();
            try{
                $params   = json_decode(file_get_contents('php://input'), true);
                 $this->objOfJwt->DecodeToken($header['Authorization']);
                if (empty($params['id']) || empty($params['remark']) || empty($params['number'])) {
                    $arr = array('Status' => "Failed",'data' => [],"msg" => REQUIRED_FIELD);
                }else{
                    $data = array(
                        'number' => $params['number'],
                        'remark' => $params['remark']
                    );
                    if ($this->Common_model->data_update('homework_evaluation',$data,array("id" => $params['id']))) {
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => [$data],"msg" => "homework marks added succesfully");
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                    }
                }
                echo json_encode($arr);
            }
            catch (Exception $e)
            {
            http_response_code('401');
            echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
            }
        }
    }
}

