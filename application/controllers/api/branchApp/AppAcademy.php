<?php 
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
    require APPPATH . '/libraries/CreatorJwt.php';
 
    class AppAcademy extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('Academy_model');
            $this->load->model('Common_model');
            $this->load->model('Student_model');
            $this->load->model('Branch_model');  
            $this->load->model('Staff_model');  
            $this->load->model('SuperAdmin_model');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

        }
//-------------------------------------------------COURSE------------------------------------------------//

        public function classdropdownlist()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $params   = $params = $this->input->post();
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                        if($data = $this->Academy_model->classdropdownlist($branchID))
                        {
                            http_response_code('200');
                               $arr = array('Status' => "Success",'data' => $data,);
                        } else {
                            http_response_code('400');
                            $arr = array(
                                'Status' => "Failed",
                                'data' => [],
                                'msg' => NO_DATA_FOUND
                            );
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

        public function sectionlist()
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
                    if($data = $this->Academy_model->fetchalldropdown('sections',$branchID)){
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $data,);
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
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
        public function sectionoftheClass()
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
                    if ($section_details = $this->Academy_model->searchsectionoftheClass($class_id,$branchID)) {
                        $arr = array('Status' => "Success",'data' => $section_details,);
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],"msg" => "No section found");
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
        public function studentDropdown()
        {
            //echo 1111; exit;
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $branchID = $jwtData['ID'];
                        $class_id= $this->input->get("class_id");
                        $section_id= $this->input->get("section_id");
                        //print_r($_GET);exit;
                        if($student_data=$this->Student_model->studentDropdown($branchID,$section_id,$class_id))
                        {
                            $arr = array('Status' => "Success",'data' => $student_data,);
                        }else{
                           $arr = array('Status' => "Failed", 'data' => []);
                        }
                      //  echo json_encode($arr);
                    }else{
                        $arr = array('Status' => "Failed","msg" => "Try to Unauthorized Access");
                    }
                    echo json_encode($arr);
                    
                }
                catch (Exception $e){
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
            }
        }
        
    
    
    
//----------------------------------------CATEGORY-----------------------------------------------//

    

        public function categoryDropdownNew()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                //$params   = json_decode(file_get_contents('php://input'), true);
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

                    if($arr = $this->Academy_model->categoryDropdownNew($branchID))
                    {
                        http_response_code('200');
                    
                        
                    } else {
                        http_response_code('200');
                        $arr = array();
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
//------------------------------------------HOLIDAY----------------------------------------------------------//
        public function addholidays()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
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

                    $params   = $this->input->post();
                    $start_date = $params['from'];
                    $newStartDate = date("Y-m-d", strtotime($start_date));
                    $end_date = $params['to'];
                    $newEndDate = date("Y-m-d", strtotime($end_date));
                    if (empty($newStartDate) || empty($newEndDate)) {
                        $arr = array('Status' => "Success",'data' => $data,"msg" => REQUIRED_FIELD);
                    }else{
                        $holidaysData = array(
                            'session' => $params['session'],
                            'holiday_title' => $params['title'],
                            'holiday_description' => $params['description'],
                            'start_date' => $newStartDate,
                            'end_date' => $newEndDate,
                            'created_by' => $branchID,
                        );
                        if ($data = $this->Academy_model->addholiday($holidaysData)) {
                            $holidaysData['id'] = $data;
                            http_response_code('200');
                            $arr = array('Status' => "Success",'data' => [$holidaysData],"msg" => "Holiday Added Successfully");
                        } else {
                            http_response_code('400');
                            $arr = array('Status' => "Failed",'data' => [],"msg" => "Holiday already exist");
                        }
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

        Public function markasHoliday()
        {
            
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $params   = $this->input->post();
                $header= $this->input->request_headers();
                $start_date = $params['date'];
                $newStartDate = date("Y-m-d", strtotime($start_date));
                $newEndDate = date("Y-m-d", strtotime($start_date));
                if (empty($newStartDate) || empty($params['title'])) {
                    $arr = array('Status' => "Success",'data' => $data,"msg" => REQUIRED_FIELD);
                }else{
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
                        $holidaysData = array(
                            'session' => $params['session'],
                            'holiday_title' => $params['title'],
                            'start_date' => $newStartDate,
                            'end_date' => $newEndDate,
                            'created_by' => $branchID,
                        );
                        if ($data = $this->Academy_model->addholiday($holidaysData)) {
                            http_response_code('200');
                            $arr = array('Status' => "Success",'data' => $holidaysData,"msg" => "Holiday Added Successfully");
                        } else {
                            http_response_code('400');
                            $arr = array('Status' => "Failed",'data' => [],"msg" => "Holiday already exist");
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
        public function editholidays()
        { 
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $params   = $this->input->post();
                $id      = $params['id'];
                $header= $this->input->request_headers();
                $start_date = $params['from'];
                $newStartDate = date("Y-m-d", strtotime($start_date));
                $end_date = $params['to'];
                $newEndDate = date("Y-m-d", strtotime($end_date));
                if (empty($newStartDate) || empty($newEndDate)) {
                    $arr = array('Status' => "Success",'data' => $data,"msg" => REQUIRED_FIELD);
                }else{
                    try
                    {
                        $this->objOfJwt->DecodeToken($header['Authorization']);
                        $holidaysData = array(
                            'session' => $params['session'],
                            'holiday_title' => $params['title'],
                            'holiday_description' => $params['description'],
                            'start_date' => $newStartDate,
                            'end_date' => $newEndDate,
                        );
                        if($data = $this->Common_model->data_update('holidays',$holidaysData,array('id'=>$id))){
                            $holidaysData['id'] = $id;
                            http_response_code('200');
                            $arr = array('Status' => "Success",'data' => [$holidaysData],"msg" => "Holidays updated Successfully");
                        } else {http_response_code('400');
                            $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                        }
                    }
                    catch (Exception $e)
                    {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                    }
                }
            }
            echo json_encode($arr);
        }
        public function getByIdholidays()
        {      //$id   = $this->input->get('id');
             $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $id   = $this->input->get('id');
                $header= $this->input->request_headers();
                    try
                    {    
                        $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                        if($data = $this->Common_model->fetch_all_table_new('holidays',array('id'=>$id))){
                            http_response_code('200');
                            $arr = array('Status' => "Success",'data' => $data,"msg" => "Holidays updated Successfully");
                        } else {
                            http_response_code('400');
                            $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                        }
                        echo json_encode($arr);exit;
                    }
                    catch (Exception $e)
                    {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                    }
                
            }
            echo json_encode($arr);
        }
        public function deleteholiday($id)
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'DELETE') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($data = $this->SuperAdmin_model->common_delete($id,'holidays')){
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

        public function holidaytablelist()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
            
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
                    $totalRows = $this->Academy_model->getTotalRowsofholiday($branchID);
                    $totalPages = ceil($totalRows / $perPage);
                    if ($totalRows == 0) {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                    } else {
                        if ($page <= 0 || $page > $totalPages) {
                            $arr = array('Status' => "Failed",'data' => [],'msg' => INVALID_PAGE_NUMBER);
                        } else {
                            $offset = ($page - 1) * $perPage;
                            $header = $this->input->request_headers();
                            if($data = $this->Frontoffice_model->fetchenquirytable($branchID,$offset,$perPage)){    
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
        public function getRoledropdownforBranch()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $branchID = $jwtData['ID'];
                    if($jwtData['role'] == 'school')
                    {
                        if ($data = $this->Branch_model->getroletabelforBranch($branchID)) {
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => $data);
                            echo json_encode($arr); exit;
                        } else {
                            http_response_code('400');
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                        }
                    }else{
                        http_response_code(401);
                        $arr = array('Status' => "failed", 'msg'=>'Try To unauthorized Access');
                    }
                    echo json_encode($arr);exit;
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                    exit;
                }
            }
        }

        public function staffsearchbyRole()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $RoleID = $this->input->get('role_id');
            $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $branchID = $jwtData['branchID'];
                    $totalRows = $this->Staff_model->getTotalRowsofstaff($branchID,$RoleID); 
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
                            $header = $this->input->request_headers();
                            if($data = $this->Staff_model->fetchstafftable($branchID,$offset,$perPage,$RoleID)){    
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

    //-------------------------------------ASSIGN TEACHER------------------------------------------------------//
    
    }
?>
