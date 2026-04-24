<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
    require_once APPPATH . '/libraries/CreatorJwt.php';
 
    class Topics extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('GeneralSetting_model');
            $this->load->model('Common_model');
            $this->load->model('Academy_model');

        }

        public function addtopic()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try{
                     $this->objOfJwt->DecodeToken($header['Authorization']);
                     $params = $this->input->post();
                    
                    if (empty($params['module_id']) || empty($params['title'])) {
                        $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
                    }else{
                        $insert_array = array(
                            'module_id' => $params['module_id'],
                            'title' => $params['title'],
                            'duration' => $params['duration'],
                            'description' => $params['description'],
                        );
                        if ($data = $this->Common_model->data_insert('topics', $insert_array)){
                            $insert_array['id'] = $data;
                            http_response_code('200');    
                            $arr = array('Status' => "Success",'data' => [$insert_array],"msg" => "Module added Successfully");
                        } else {
                            http_response_code('500');    
                            $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                        }
                    
                    }
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }

        
        public function edittopics()
        { 
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $params   = $this->input->post();
                $header= $this->input->request_headers();
                try{
                     $this->objOfJwt->DecodeToken($header['Authorization']);
                     $params = $this->input->post();
                    
                    if (empty($params['module_id']) || empty($params['title'])) {
                        $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
                    }else{
                        $insert_array = array(
                            'module_id' => $params['module_id'],
                            'title' => $params['title'],
                            'duration' => $params['duration'],
                            'description' => $params['description'],
                        );
                        if($this->Common_model->data_update('topics',$insert_array,array('id'=>$params['id']))){
                            http_response_code('200');
                            $arr = array('Status' => "Success",'data' => [$params],"msg" => "Module updated Successfully"
                            );
                        } else {
                            http_response_code('500');
                            $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                        }
                    }
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }
        public function deletetopics($id)
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'DELETE') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try{    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($data = $this->Common_model->data_remove('topics',array("id" => $id))){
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
        

        public function topictable()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
            $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $page = $this->input->get('page');
                    $perPage = $this->input->get('per_page');
                    $module_id = $this->input->get('module_id');
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $totalRows = $this->GeneralSetting_model->getTotalRowsofTopicstable($branchID,$module_id); 
                    // echo $totalRows;exit;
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
                        } else {
                            $offset = ($page - 1) * $perPage;
                            if($data = $this->GeneralSetting_model->getTotalRowsofTopicstable($branchID,$module_id,$offset,$perPage)){    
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

        public function gettopicData()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try{    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $id = $this->input->get('id');
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    if ($data = $this->GeneralSetting_model->gettopicDatabyID($id))
                    {    
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $data,"msg" => "Here is your Topic data");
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

        public function importTopicData()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try{    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $params = $this->input->post();
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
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
                                if (empty($val['title']) || empty($params['module_id']) ) {
                                    $validationPassed = false;
                                    break;
                                }
                            }
                            if ($validationPassed) {
                                if (!empty($result)) {
                                    foreach($result as $key=>$val)
                                    {    
                                        $topics_Data=array(
                                            'module_id' => $params['module_id'],
                                            'title' => $val['title'],
                                            'description' => $val['description'],
                                            'fk_branchID' =>$branchID,
                                            'duration' => $val['duration']
                                        );
                                        //print_r($arr_new);exit;
                                        if($data=$this->Common_model->data_insert('topics',$topics_Data))
                                        {
                                            http_response_code('200');
                                            $arr = array(
                                                'Status' => "Success",
                                                'data' => $data,
                                                "msg" => "Topics added Successfully"
                                            );
                                        }else{
                                            http_response_code('500');
                                            $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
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
                }
                catch (Exception $e)
                {
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }

        public function addmodule()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                
                
                $header= $this->input->request_headers();
                try{
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $params = $this->input->post();
                //
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    if (empty($params['class']) || empty($params['section']) || empty($params['subject']) || empty($params['title'])) {
                        $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
                    }else{
                        $insert_array = array(
                            'class' => $params['class'],
                            'subject' => $params['subject'],
                            'section' => $params['section'],
                            'title' => $params['title'],
                            'fk_branchID' =>$branchID,
                        );
                        if ($data = $this->Common_model->data_insert('module', $insert_array)){
                            $insert_array['id'] = $data;
                            http_response_code('200');    
                            $arr = array('Status' => "Success",'data' => [$insert_array],"msg" => "Module added Successfully");
                        } else {
                            http_response_code('500');    
                            $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                        }
                    
                    }
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }

        
        public function editmodule()
        { 
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $params   = $this->input->post();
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
                    if (empty($params['class']) || empty($params['section']) || empty($params['subject']) || empty($params['title'])) {
                        $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
                    }else{
                        $insert_array = array(
                            'class' => $params['class'],
                            'subject' => $params['subject'],
                            'section' => $params['section'],
                            'title' => $params['title'],
                        );
                        if($data = $this->Common_model->data_update('module',$insert_array,array('id'=>$params['id']))){
                            http_response_code('200');
                            $arr = array('Status' => "Success",'data' => [$params],"msg" => "Module updated Successfully"
                            );
                        } else {
                            http_response_code('500');    
                            $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                        }
                    }
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }
        public function deletemodule($id)
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'DELETE') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try{    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($data = $this->Common_model->data_remove('module',array("id" => $id))){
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
        

        public function moduletable()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
            $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $page = $this->input->get('page');
                    $perPage = $this->input->get('per_page');
                    $class = $this->input->get('class');
                    $section = $this->input->get('section');
                    $subject = $this->input->get('subject');
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $totalRows = $this->GeneralSetting_model->getTotalRowsofTopictable($branchID,$class,$subject,$section); 
                    // echo $totalRows;exit;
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
                        } else {
                            $offset = ($page - 1) * $perPage;
                            $header = $this->input->request_headers();
                            if($data = $this->GeneralSetting_model->getTotalRowsofTopictable($branchID,$class,$subject,$section,$offset,$perPage)){    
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

        public function getmoduleData()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try{    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $id = $this->input->get('id');
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    if ($data = $this->Common_model->showalldata('module',$id,$branchID))
                    {    
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $data,"msg" => "Here is your Topic data");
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

        public function getmoduleDropdownbyClassSubject()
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
                    $class = $this->input->get('class_id');
                    $subject = $this->input->get('subject_id');
                    $section = $this->input->get('section_id');
                    if($data = $this->GeneralSetting_model->getmoduleDropdown($branchID,$class,$subject,$section))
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
        public function gettopicsbyModule()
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
                    $module = $this->input->get('module');
                    if($data = $this->GeneralSetting_model->gettopicsbyModeulID($module))
                    {
                        http_response_code('200');
                        $arr = array('Status' => "Failed",'data' => $data,'msg' => "Topic data found.");
                        echo json_encode($arr);exit;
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
        public function assigntopicTimetable()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $params = $this->input->post();
                $header= $this->input->request_headers();
                try{    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    //$params   = json_decode(file_get_contents('php://input'), true);
                    if(!empty($params))
                    {
                        if (empty($params['module_id']) || empty($params['topic'])) {
                            $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
                        }else{
                            if($jwtData['role'] == 'school')
                            {
                                $staffID = '';
                                $branchID = $jwtData['ID'];
                            }else{
                                $staffID = $jwtData['ID'];
                                $branchID = $jwtData['branchID'];
                            }
                            $all_assigned = false;
                            if($data = $this->GeneralSetting_model->checkmoduleTimetable($params['module_id']))
                            {
                                foreach($params['topic'] as $key => $value)
                                {
                                    $insert_array = array(
                                        'start_time' => $value['start_time'],
                                        'end_time' => $value['end_time'],
                                        'module_id' => $params['module_id'],
                                        'topics_id' => $value['topics_id'],
                                        'staff_id' => $value['staff_id'],
                                        'date' => $value['date']
                                    );
                                    if ($this->Common_model->data_insert('topic_timetable',$insert_array))
                                    {
                                        $all_assigned=true;
                                    }else{
                                        $all_assigned=false;
                                    }
                                }
                                if($all_assigned)
                                {    http_response_code('200');
                                    $arr = array('Status' => "Success",'data' => [$insert_array],"msg" => "Late fine updated Successfully");
                                } else {
                                    http_response_code('500');
                                    $arr = array('failed' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                                }
                            }else{
                                $arr = array('Status' => "failed",'data' => [],"msg" => "please try again later");
                            }
                        }
                    }else{
                        $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
                    }
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }
        public function addReminderOption()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try{
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $params = $this->input->post();
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    if (empty($params['title'])) {
                        $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
                    }else{
                        $insert_array = array(
                            'title' => $params['title'],
                            'fk_branchID' => $branchID,
                        );
                        if ($data = $this->Common_model->data_insert('topic_reminder', $insert_array)){
                            $insert_array['id'] = $data;
                            http_response_code('200');    
                            $arr = array('Status' => "Success",'data' => [$insert_array],"msg" => "Module added Successfully");
                        } else {
                            http_response_code('500');    
                            $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                        }
                    
                    }
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }
    
            
            public function editReminderOption()
            { 
                $method = $this->input->server('REQUEST_METHOD');
                if ($method != 'POST') {
                    echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                } else {
                    $params   = $this->input->post();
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
                        if (empty($params['title'])) {
                            $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
                        }else{
                            $insert_array = array(
                                'title' => $params['title'],
                            );
                            if($data = $this->Common_model->data_update('topic_reminder',$insert_array,array('id'=>$params['id']))){
                                http_response_code('200');
                                $arr = array('Status' => "Success",'data' => [$params],"msg" => "Module updated Successfully"
                                );
                            } else {
                                http_response_code('500');    
                                $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                            }
                        }
                    }
                    catch (Exception $e){
                        http_response_code('401');
                        echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                    }
                    echo json_encode($arr);
                }
            }
            public function deletereminder($id)
            {
                $method = $this->input->server('REQUEST_METHOD');
                if ($method != 'DELETE') {
                    echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                } else {
                    $header= $this->input->request_headers();
                    try{    
                        $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                        if($data = $this->Common_model->data_remove('topic_reminder',array("id" => $id))){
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
            
    
            public function topic_remindertable()
            {
                $method = $this->input->server('REQUEST_METHOD');
                if ($method != 'GET') {
                    echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                } else {
                $header= $this->input->request_headers();
                    try {
                        $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                        $page = $this->input->get('page');
                        $perPage = $this->input->get('per_page');
                        $module_id = $this->input->get('module_id');
                        if($jwtData['role'] == 'school')
                        {
                            $staffID = '';
                            $branchID = $jwtData['ID'];
                        }else{
                            $staffID = $jwtData['ID'];
                            $branchID = $jwtData['branchID'];
                        }
                        $totalRows = $this->Common_model->fetch_all_table_RowCount('topic_reminder',array("fk_branchID" => $branchID)); 
                        // echo $totalRows;exit;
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
                            } else {
                                $offset = ($page - 1) * $perPage;
                                if($data = $this->Common_model->fetch_all_table_Pagination('topic_reminder',array("fk_branchID" => $branchID),$perPage,$offset)){    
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
    
            public function getReminderData()
            {
                $method = $this->input->server('REQUEST_METHOD');
                if ($method != 'GET') {
                    echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                } else {
                    $header= $this->input->request_headers();
                    try{    
                        $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                        $id = $this->input->get('id');
                        if($jwtData['role'] == 'school')
                        {
                            $staffID = '';
                            $branchID = $jwtData['ID'];
                        }else{
                            $staffID = $jwtData['ID'];
                            $branchID = $jwtData['branchID'];
                        }
                        if ($data = $this->Common_model->showalldata('topic_reminder',$id,$branchID))
                        {    
                            http_response_code('200');
                            $arr = array('Status' => "Success",'data' => $data,"msg" => "Here is your Topic data");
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
    
            public function add_staffTopicReminder()
            {
                $method = $this->input->server('REQUEST_METHOD');
                if ($method != 'POST') {
                    echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                } else {
                    $header= $this->input->request_headers();
                    try{
                        $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                        $params = $this->input->post();
                        
                        if($jwtData['role'] == 'school')
                        {
                            $staffID = '';
                            $branchID = $jwtData['ID'];
                        }else{
                            $staffID = $jwtData['ID'];
                            $branchID = $jwtData['branchID'];
                        }
                        if (empty($params) || empty($params['reminder_id'])) {
                            $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
                        }else{
                            $all_assigned=false;
                            if ($this->GeneralSetting_model->existTopicReminder($branchID))
                            {
                                foreach($params['reminder_id'] as $value)
                                {
                                    $insert_array = array(
                                        'fk_branchID' => $branchID,
                                        'reminder_id' => $value,
                                        'sms' => $params['is_sms'],
                                        'email' => $params['is_email'],
                                        'notification    ' => $params['is_push_notification'],
                                    );
                                    if ($this->Common_model->data_insert('topic_reminder',$insert_array))
                                    {
                                        $all_assigned=true;
                                    }else{
                                        $all_assigned=false;
                                    }
                                }
                            }
                            if($all_assigned)
                            {    http_response_code('200');
                                $arr = array('Status' => "Success",'data' => [$insert_array],"msg" => "Late fine updated Successfully");
                            } else {
                                http_response_code('500');
                                $arr = array('failed' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                            }
                        
                        }
                    }
                    catch (Exception $e){
                        http_response_code('401');
                        echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                    }
                    echo json_encode($arr);
                }
            }

            public function getTeacherDropdown()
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
                    if($data = $this->Academy_model->getteacher($branchID))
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
    }
?>
