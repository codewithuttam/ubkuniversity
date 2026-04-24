<?php 
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
    require APPPATH . '/libraries/CreatorJwt.php';
 
    class Observation extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('Exam_model');
            $this->load->model('Common_model');
            $this->load->model('Branch_model');
            $this->load->model('Attendace_model');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

        }

        
    public function addObservationType()
    { 
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            //$params   = json_decode(file_get_contents('php://input'), true);
            $params = $this->input->post();
            if (empty($params['title'])) {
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
                        'fk_branchID' => $branchID,
                        'title' => $params['title'],
                        'remarks' => $params['remarks'],
                    );
                    if ($data = $this->Common_model->data_insert('observation_type', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $insert_array,"msg" => "Exam Type added Successfully");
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

    public function getObservationtypeTable()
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
                if($jwtData['role'] == 'school')
                {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                }else{
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Common_model->fetch_all_table_RowCount("observation_type", array("fk_branchID" => $branchID));
                if($totalRows > $perPage ){
                    $totalPages = ceil($totalRows / $perPage);
                }else{
                    $totalPages =1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                } else {
                    
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => INVALID_PAGE_NUMBER);
                    } else {
                        $offset = ($page - 1) * $perPage;    
                        if ($data = $this->Common_model->fetch_all_table_Pagination('observation_type',  array("fk_branchID" => $branchID), $perPage, $offset)) {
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
    public function editObservationtype()
    { 
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            $params = $this->input->post();
            if (empty($params['title'])) {
                $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
            }else{
                try{    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $insert_array = array(
                        'title' => $params['title'],
                        'remarks' => $params['remarks']
                    );
                    if($data = $this->Common_model->data_update('observation_type',$insert_array,array('id'=>$params['id']))){
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => [$insert_array],"msg" => "Exam Type updated Successfully");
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
    public function getObservationtypebyID()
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
                if ($data = $this->Common_model->getdatabyID('observation_type',array("id" => $id,"fk_branchID" => $branchID),$branchID))
                {    
                    http_response_code('200');
                    echo json_encode($data);exit;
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

    public function deleteObservationType($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            try
            {    
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($data = $this->Common_model->data_remove('observation_type',array("id" => $id))){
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

    public function getObservationTypeDropdown()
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
                if($data = $this->Common_model->commonDropdown('observation_type',array("fk_branchID" => $branchID),'id as value ,title as label'))
                {
                    http_response_code('200');
                    echo json_encode($data);exit;
                } else {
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
      public function addObservation()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {  
                $params = $this->input->post();
                $header= $this->input->request_headers();
                try{    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if (!empty($params)){
                        if (empty($params['name']) || empty($params['description'])) {
                            $arr = array(
                                'Status' => "failed",
                                'data' => [],
                                "msg" => REQUIRED_FIELD
                            );
                        }else{
                            if($jwtData['role'] == 'school')
                            {
                                $staffID = '';
                                $branchID = $jwtData['ID'];
                            }else{
                                $staffID = $jwtData['ID'];
                                $branchID = $jwtData['branchID'];
                            }
                            $result = '';
                            $insert_array = array(
                                'name' => $params['name'],
                                'description' => $params['description'],
                                'fk_branchId' => $branchID,
                            );
                            if ($fk_observation_id = $this->Common_model->data_insert('observation',$insert_array)) {
                                if (isset($params['observation'])) {
                                    foreach($params['observation'] as $assesments){
                                        $data = array(
                                            'fk_observation_id' => $fk_observation_id,
                                            'fk_obs_type_id' => $assesments['observationType'],
                                            'ful_marks' => $assesments['marks'],
                                            'passing_marks' => $assesments['passing_marks'],
                                            );
                                        if ($subjectID = $this->Common_model->data_insert('assign_observation', $data)) {
                                            $result = true;
                                        }
                                    }
                                }else{
                                    $result = true;
                                }
                                if($result){
                                    http_response_code('200');
                                    $arr = array('Status' => "Success",'data' => $params,"msg" => "Assesment Added Succesfully");
                                }else{
                                    http_response_code('400');
                                    $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                                }
                            } else {
                                http_response_code('500');
                                $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                            }
                        
                        }
                    } else { 
                        $arr = array('Status' => "Failed",'data' => [],"msg" => REQUIRED_FIELD);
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
        public function editObservation()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {  
                $params = $this->input->post();
                $header= $this->input->request_headers();
                try{    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if (!empty($params)){
                        if (empty($params['name']) || empty($params['id']) || empty($params['description'])) {
                            $arr = array(
                                'Status' => "failed",
                                'data' => [],
                                "msg" => REQUIRED_FIELD
                            );
                        }else{
                           // print_r($params['observation']);exit;
                            if($jwtData['role'] == 'school')
                            {
                                $staffID = '';
                                $branchID = $jwtData['ID'];
                            }else{
                                $staffID = $jwtData['ID'];
                                $branchID = $jwtData['branchID'];
                            }
                            $id = $params['id'];
                            $result = '';
                            $insert_array = array(
                                'name' => $params['name'],
                                'description' => $params['description'],
                                'fk_branchId' => $branchID,
                            );
                            $this->Common_model->data_update('observation',$insert_array,array('id' => $id));
                            if (isset($params['observation'])) {
                                foreach($params['observation'] as $observation){
                                    $data = array(
                                        'fk_observation_id' => $id,
                                        'fk_obs_type_id' => $observation['observationType'],
                                        'ful_marks' => $observation['ful_marks'],
                                        'passing_marks' => $observation['passing_marks'],
                                        );
                                    if(($observation['id']) != null){
                                        $this->Common_model->data_update('assign_observation',$data,array('id' => $observation['id']));
                                        $result = true;
                                    }else{
                                        //$data['fk_assesment_id'] = $id;
                                        $subjectID = $this->Common_model->data_insert('assign_observation', $data);
                                        $result = true;
                                    }
                                }
                            }else{
                                $result = true;
                            }
                            if($result){
                                http_response_code('200');
                                $arr = array('Status' => "Success",'data' => $params,"msg" => "Assesment Added Succesfully");
                            }else{
                                http_response_code('400');
                                $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                            }
                        
                        }
                    } else { 
                        $arr = array('Status' => "Failed",'data' => [],"msg" => REQUIRED_FIELD);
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
        
        public function deleteObservation($id){

            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'DELETE') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                exit;
            } else {
                $header = $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($data = $this->Exam_model->deleteObservation($id)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
                echo json_encode($arr);
            }
        }

        public function getObservationTable()
         {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
            $header= $this->input->request_headers();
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
                    $i=1;
                    if($observations_list=$this->Exam_model->getObservationlist($branchID))
                    {    
                        foreach($observations_list as $key=>$observations)
                        {
                            $observations_list[$key]['index']=$i;
                            $assignedObservation=$this->Exam_model->getAssignedObservation($observations['id'],$branchID);

                            $observations_list[$key]['children']= $assignedObservation;
                            $i++;
                        }
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $observations_list);
                    }else{
                        $arr = array('Status' => "Failed",'data' => [],"msg" => "No data found");
                    }
                    echo json_encode($arr);exit;
                }
                catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
                }
                
            }
        }

        public function getObservationDatabyID()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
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
                    $id = $this->input->get('id');
                    if ($data = $this->Common_model->fetch_all_table_new('observation',array('id'=>$id))) {
                        $observationdata=$data[0];
                            if ($assign_observation = $this->Common_model->fetch_all_table_new('assign_observation',array('fk_observation_id'=>$id) )) {
                                $observationdata['observation']= $assign_observation;
                            }
                        //}
                        $arr = array('Status' => "Success", 'data' => $observationdata);
                        echo json_encode($arr); exit;
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }

        public function deleteAssesment($id)
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'DELETE') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($data1 = $this->Common_model->data_remove('assesment',array("id" => $id))){
                        if($data2 = $this->Common_model->data_remove('assesment_type',array("fk_assesment_id" => $id))){
                            http_response_code('200');
                            $arr= array('Status'=>"Success",'data'=>$data2,"msg"=>"Data deleted Successfully");
                        }else{
                            http_response_code('400');
                            $arr= array('Status'=>"Failed",'data'=>[],"msg"=>"sorry please try again");
                        }
                    }else{
                        http_response_code('400');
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
    }


?>
