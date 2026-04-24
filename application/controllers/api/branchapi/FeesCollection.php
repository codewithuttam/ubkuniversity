<?php 
if(!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
    require_once APPPATH . '/libraries/CreatorJwt.php';
    class FeesCollection extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            header('Content-Type: application/json'); 
            $this->load->model('FeesCollection_model');
            $this->load->model('Academy_model');
            $this->load->model('Common_model');
        }
    //----------------------------------------FeesType-------------------------------------------//
    public function addfeestype()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            if (empty($params['name']) || empty($params['duration'])) {
                $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
            }else{
                try{    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $branchID = $jwtData['ID'];
                    $insert_array = array(
                        'type' => $params['name'],
                        'fees_duration' => $params['duration'],
                        'extra_curricular_activity' => $params['extra_curricular_activity'],
                        'code' => $params['code'],
                        'description' => $params['description'],
                        'fk_branchID'=>$branchID,
                        'fk_subject_id'=>$params['subject'],
                        'is_active' => 'yes'
                    );
                    if ($data = $this->Common_model->data_insert('feetype',$insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $insert_array,"msg" => "Fees type added Successfully");
                    } else {
                        http_response_code('500');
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

    public function editfeesType()
    { 
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            $params = $_POST;
            $id      = $params['id'];
            if (empty($params['name']) || empty($params['duration'])) {
                $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
            }else{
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
                    $insert_array = array(
                        'type' => $params['name'],
                        'fees_duration' => $params['duration'],
                        'code' => $params['code'],
                        'description' => $params['description'],
                    );
                    if($data = $this->Common_model->data_update('feetype',$insert_array,array('id'=>$id))){
                        $insert_array['id'] = $id;
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => [$insert_array],"msg" => "Fees type updated Successfully");
                    } else {
                        http_response_code('500');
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

    public function feesTypeShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            $id   = $this->input->get('id');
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
                if ($data = $this->Common_model->showalldata('feetype',$id,$branchID))
                {    
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $data,"msg" => "Fees type data");
                } else {
                    $arr = array('Status' => "Failed",'data' => [],"msg" => "No data found");
                }
            }
            catch (Exception $e){
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
            }
            echo json_encode($arr);
        }
    }

    public function deletefeesType($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header= $this->input->request_headers();
            try{    
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($data = $this->Common_model->data_remove('feetype',array("id" => $id))){
                    http_response_code('200');
                    $arr= array('Status'=>"Success",'data'=>$data,"msg"=>"Data deleted Successfully");
                }else{
                    http_response_code('500');
                    $arr= array('Status'=>"Failed",'data'=>[],"msg"=>"sorry please try again");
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

    public function feesTypeDropdown()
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
                if($data = $this->FeesCollection_model->getfeestype($branchID))
                {
                    http_response_code('200');
                    echo json_encode($data);exit;
                } else {
                    http_response_code('500');
                    $arr = array();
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

    public function feesTypeTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $all = $this->input->get('all');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['ID'];
                if($jwtData['role'] == 'school')
                {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                }else{
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if(isset($all)&&$all=='YES')
                {
                    if($data = $this->Common_model->fetchfrontofficeAllDdata('feetype',$branchID))
                    {
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $data,);
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND
                        );
                    }
                    exit;
                }else{
                    $totalRows = $this->Common_model->getTotalRows("feetype", $branchID);
                    if ($totalRows == 0) {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                    } else {
                        if($totalRows > $perPage ){
                            $totalPages = ceil($totalRows / $perPage);
                        }else{
                            $totalPages =1;
                        }
                        if ($page <= 0 || $page > $totalPages) {
                            $arr = array('Status' => "Failed",'data' => [],'msg' => INVALID_PAGE_NUMBER);
                        } else {
                            $offset = ($page - 1) * $perPage;
                            if ($data = $this->Common_model->fetchfrontofficetable('feetype', $branchID, $offset, $perPage)) {
                                http_response_code('200');
                                $arr = array(
                                    'Status' => "Success",
                                    'data' => $data,
                                    'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
                                );
                            } else {
                                $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                            }
                        }
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function feestypeDuration()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try{    
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['ID'];
                if ($data = $this->FeesCollection_model->durationdata($params['id']))
                {    
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $data,"msg" => "Fees type data");
                } else {
                    $arr = array('Status' => "Failed",'data' => [],"msg" => "No data found");
                }
            }
            catch (Exception $e){
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
            }
            echo json_encode($arr);
        }
    }
//--------------------------------------FEES MASTER-------------------------------------------//
    public function addfeesMaster()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            $params = $this->input->post();
            if (empty($params['class_id']) || empty($params['feetype_id'])) {
                $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
            }else{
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
                    $insert_array = array(
                        'class_id' => $params['class_id'],
                        'fk_branchID' => $branchID,
                        'is_active'   => 'yes',
                        'feetype_id' => $params['feetype_id'],
                        'fees_group_id' => $params['fees_group'],
                        'caragory_id'=>$params['caragory_id'],
                        'duration' => $params['duration'],
                        'extra_curricular_activity' => $params['extra_curricular_activity'],
                         'session_id' => $params['session_id'],
                        'due_date' => $params['date'],
                        'amount'   =>  $params['amount'],
                    );
                    if ($data = $this->Common_model->data_insert('fee_groups_feetype',$insert_array)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $insert_array,"msg" => "Fees master added Successfully");
                    } else {
                        http_response_code('500');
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

    public function editfeesMaster()
    { 
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            //$params   = json_decode(file_get_contents('php://input'), true);
            $params = $this->input->post();
            $id      = $params['id'];
            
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
                    $insert_array = array(
                        'due_date' => $params['date'],
                        'amount'   =>  $params['amount']
                    );

                    if($data = $this->Common_model->data_update('fee_groups_feetype',$insert_array,array('id'=>$id))){
                        $insert_array['id'] = $id;
                        $arr = array('Status' => "Success",'data' => [$insert_array],"msg" => "Fees master updated Successfully");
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

    public function feesMasterShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            $id   = $this->input->get('id');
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
                if ($data = $this->Common_model->showalldata('fee_groups_feetype',$id,$branchID))
                {    
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $data,"msg" => "Fees type data");
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed",'data' => [],"msg" => "No data found");
                }
            }
            catch (Exception $e){
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
            }
            echo json_encode($arr);
        }
    }

    public function deletefeesMaster($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header= $this->input->request_headers();
            try
            {    
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($data = $this->Common_model->data_remove('fee_groups_feetype',array("id" => $id))){
                    http_response_code('200');
                    $arr= array('Status'=>"Success",'data'=>$data,"msg"=>"Data deleted Successfully");
                }else{
                    $arr= array('Status'=>"Failed",'data'=>[],"msg"=>"sorry please try again");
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

    public function feesmasterTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
        } else {
            $class = $this->input->get('class_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($jwtData['role'] == 'school')
                {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                }else{
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $active_session= $jwtData['active_session'];
                //print_r($jwtData);exit;
                    
                if (empty($class)|| $class==0) {
                        $arr = array('Status' => "Success","msg" => REQUIRED_FIELD);
                    }else{

                        $student_category= $this->FeesCollection_model->student_category($branchID,$class);
                        foreach($student_category as $key=>$category)
                        {
                            $data = $this->FeesCollection_model->fetchFeesmasterAllDdata($branchID,$category['student_cat_id'],$class,$active_session);
                            $student_category [$key]["child"]= $data;
                        }
                        http_response_code(200);
                        echo json_encode($student_category);exit;
                }
            
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function extraCurricularActivitiesFess()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
        } else {
            $student_id = $this->input->get('student_id');
            $class = $this->input->get('class_id');
            $student_cat_id = $this->input->get('category_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($jwtData['role'] == 'school')
                {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                }else{
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $active_session= $jwtData['active_session'];
               // print_r($jwtData);exit;
                    
                if (empty($student_id)|| $student_id==0) {
                        $arr = array('Status' => "Success","msg" => REQUIRED_FIELD);
                    }else{
                            $data = $this->FeesCollection_model->extraCurricularActivitiesFess($branchID,$class,$active_session,$student_cat_id); 
                            $assigned_data = $this->Common_model->fetch_all_table_new('assign_extracurricular',array('fk_student_id'=>$student_id)); 
                            http_response_code(200);
                               $arr= array('data'=>$data,'assigned_data'=>$assigned_data);
                }
                echo json_encode($arr);
            
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            
            
        }
    }
    public function extracurricularFees()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($jwtData['role'] == 'school')
                {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                }else{
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                    $active_session= $jwtData['active_session'];
                    $student_id = $this->input->post('student_id');
                    $fee_groups_feetype_id = $this->input->post('fee_groups_feetype_id');
                   if (empty($student_id)|| $student_id==0 ) {
                        $arr = array('Status' => "Success","msg" => REQUIRED_FIELD);
                    }else{
                        if($this->FeesCollection_model->extracurricularFees($student_id,$fee_groups_feetype_id,$active_session))
                        {
                            http_response_code(200);
                               $arr= array('Status' => "Success", "msg"=>" Assigned Successfully");
                        }else{
                            
                                $arr= array('Status' => "failed", "msg"=>"!ohh someting Went Wrong");
                        }
                            
                  }
                      echo json_encode($arr);
                   

            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            
            
        }
    }

//-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_FEES DISCOUNT-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-//
    public function addfeesdiscount()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            $params = $this->input->post();
            $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
            if ($auth === '') {
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => "Authorization header missing"));exit;
            }
            $name_raw = isset($params['name']) ? $params['name'] : '';
            $code_raw = isset($params['code']) ? $params['code'] : '';
            $amount_raw = isset($params['amount']) ? $params['amount'] : null;
            $session_raw = isset($params['session_id']) ? $params['session_id'] : 0;
            $name = is_string($name_raw) ? trim($name_raw) : '';
            if (strlen($name) > 100) { $name = substr($name,0,100); }
            $code = is_string($code_raw) ? trim($code_raw) : '';
            if (strlen($code) > 32) { $code = substr($code,0,32); }
            if ($code !== '' && !preg_match('/^[A-Za-z0-9_-]+$/', $code)) {
                http_response_code('400');
                echo json_encode(array('Status' => "Failed",'data' => [],"msg" => "invalid code"));exit;
            }
            $amount = is_numeric($amount_raw) ? floatval($amount_raw) : -1;
            if ($amount < 0) { $amount = -1; }
            $session_id = is_numeric($session_raw) ? intval($session_raw) : 0;
            $description_raw = isset($params['description']) ? $params['description'] : '';
            $description = is_string($description_raw) ? trim($description_raw) : '';
            if (strlen($description) > 2000) { $description = substr($description,0,2000); }
            if ($name === '' || $amount < 0 || $code === '') {
                $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
            }else{
                try{
                    $jwtData = $this->objOfJwt->DecodeToken($auth);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                    }else{
                        $staffID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                        $branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
                    }
                    if ($branchID <= 0) {
                        http_response_code('400');
                        echo json_encode(array( "status" => false, "message" => "invalid branch id"));exit;
                    }
                    $insert_array = array(
                        'name' => $name,
                        'code' => $code,
                        'description' => $description,
                        'amount'=> $amount,
                        'is_active' => 'yes',
                        'session_id'=> $session_id,
                        'fk_branchID'=>$branchID
                    );
                    if ($data = $this->Common_model->data_insert('fees_discounts',$insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $insert_array,"msg" => "Fees discount added Successfully");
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
    public function editfeesdiscount()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            //$params   = json_decode(file_get_contents('php://input'), true);
            $params = $this->input->post();
            $id = $params['id'];
            if (empty($params['name']) || empty($params['amount']) || empty($params['code'])) {
                $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
            }else{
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
                    $set_array = array(
                        'name' => $params['name'],
                        'code' => $params['code'],
                        'description' => $params['description'],
                        'session_id'=>$params['session_id'],
                        'amount'=>$params['amount'],
                    );
                    if ($data = $this->Common_model->data_update('fees_discounts',$set_array,array('id' => $id))) {
                        $set_array['id'] = $id;
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => [$set_array],"msg" => "Fees type updated Successfully");
                    } else {
                        http_response_code('500');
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
    public function deletefeesdiscount($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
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
                if ($data = $this->Common_model->data_remove('fees_discounts',array('id'=>$id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $data,"msg" => "Fees discount removed Successfully");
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
    public function fetchfeesdiscount()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $all = $this->input->get('all');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($jwtData['role'] == 'school')
                {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                }else{
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if(isset($all)&&$all=='YES')
                {
                    if($data = $this->Common_model->fetchfrontofficeAllDdata('fees_discounts',$branchID))
                    {
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $data,);
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND
                        );
                    }
                    exit;
                }else{
                    $totalRows = $this->FeesCollection_model->fetchfeestotalRows($branchID);
                    if ($totalRows == 0) {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                    } else {
                        $totalPages = ceil($totalRows / $perPage);
                        if ($page <= 0 || $page > $totalPages) {
                            $arr = array('Status' => "Failed",'data' => [],'msg' => INVALID_PAGE_NUMBER);
                        } else {
                            $offset = ($page - 1) * $perPage;
                            $header = $this->input->request_headers();
                            if ($data = $this->FeesCollection_model->fetchfeesdiscountdata($branchID,$offset,$perPage)) {
                                http_response_code('200');
                                $arr = array(
                                    'Status' => "Success",
                                    'data' => $data,
                                    'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
                                );
                            } else {
                                http_response_code('500');
                                $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                            }
                        }
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function fetchfeesdiscountbyid()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($jwtData['role'] == 'school')
                {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                }else{
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->showalldata('fees_discounts', $id,$branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $data,"msg" => "Fees discount data");
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function feesdiscountDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            $params   = $_POST;
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($jwtData['role'] == 'school')
                {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                }else{
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->getdropdown('fees_discounts',$branchID,'id','name')) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        );
                } else {
                    $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    //-------------------------------------FEES GROUP---------------------------------------------//
    public function addfeesgroup()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            // $params   = json_decode(file_get_contents('php://input'), true);
            $params = $_POST;
            if (empty($params['name'])) {
                $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
            }else{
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
                    $insert_array = array(
                        'name' => $params['name'],
                         'description' => $params['description'],
                        'fk_branchID' => $branchID,
                        'is_active'   => 'yes'
                    );
                    if ($data = $this->Common_model->data_insert('fee_groups',$insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $insert_array,"msg" => "Fees group added Successfully");
                    } else {
                        http_response_code('500');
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

    public function editfeesgroup()
    { 
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            $params = $_POST;
            $id      = $params['id'];
            if (empty($params['name'])) {
                $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
            }else{
                try{    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $branchID = $jwtData['ID'];
                    $insert_array = array(
                        'name' => $params['name'],
                         'description' => $params['description'],
                    );
                    if($data = $this->Common_model->data_update('fee_groups',$insert_array,array('id'=>$id))){
                        $insert_array['id'] = $id;
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => [$insert_array],"msg" => "Feesgroup updated Successfully");
                    } else {
                        http_response_code('500');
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

    public function feesgroupShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            $id = $this->input->get('id');
            try{    
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['ID'];
                if ($data = $this->Common_model->showalldata('fee_groups',$id,$branchID))
                {    
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $data,"msg" => "Fees type data");
                } else {
                    $arr = array('Status' => "Failed",'data' => [],"msg" => "No data found");
                }
            }
            catch (Exception $e){
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
            }
            echo json_encode($arr);
        }
    }

    public function deletefeesgroup($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            try
            {    
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($data = $this->Common_model->data_remove('fee_groups',array("id" => $id))){
                    http_response_code('200');
                    $arr= array('Status'=>"Success",'data'=>$data,"msg"=>"Data deleted Successfully");
                }else{
                    http_response_code('500');
                    $arr= array('Status'=>"Failed",'data'=>[],"msg"=>"sorry please try again");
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

    public function feesgroupDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            try{
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['ID'];
                if($data = $this->Common_model->getdropdown('fee_groups',$branchID,'id','name'))
                {
                    http_response_code('200');
                    echo json_encode($data);exit;
                } else {
                    $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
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

    public function feesgroupTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['ID'];
                $totalRows = $this->Common_model->getTotalRows("fee_groups", $branchID);
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                } else {
                    $totalPages = ceil($totalRows / $perPage);
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => INVALID_PAGE_NUMBER);
                    } else {
                        $offset = ($page - 1) * $perPage;
                        $header = $this->input->request_headers();
                        
                        if ($data = $this->Common_model->fetchfrontofficetable('fee_groups', $branchID, $offset, $perPage)) {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
                            );
                        } else {
                            $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                        }
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
}

