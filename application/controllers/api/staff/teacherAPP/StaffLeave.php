<?php 
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require APPPATH . '/libraries/CreatorJwt.php';
class StaffLeave extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Common_model');
        $this->load->model('HumanResource_model');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, authorization, X-Requested-With');
    }

    public function leavetypeDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            try
            {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $branchID = $jwtData['branchID'];
                if($data = $this->Common_model->commonDropdown('leave_types',array("fk_branchID" => $branchID),"id as value,type as label"))
                {
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $data);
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

    public function staffleavetypelist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try{
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $branchID = $jwtData['branchID'];
                $staffID = $jwtData['ID'];
                if($data = $this->Staff_model->fetchleavetyperequest($staffID,$params['leave_type_id']))
                {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => NO_DATA_FOUND
                    );
                }
            }
            catch (Exception $e){
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
            }
            echo json_encode($arr);
        }
    }

    public function applyLeave()
    { 
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
            try{
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $branchID = $jwtData['branchID'];
                $staffID    = $jwtData['ID'];
                $params   = json_decode(file_get_contents('php://input'), true);
                if (empty($params['leave_type']) || empty($params['to_date']) || empty($params['from_date'])) {
                    $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
                }else{
                    $datetime1 = new DateTime($params['from_date']);
                    $datetime2 = new DateTime($params['to_date']);
                    $interval = $datetime1->diff($datetime2);
                    $total_days = $interval->days + 1;

                    $insert_array = array(
                        'staff_id' => $staffID,
                        'leave_type_id' =>$params['leave_type'],
                        'leave_from' =>$params['from_date'],
                        'leave_to' => $params['to_date'],
                        'leave_days' => $total_days,
                        'date' => date('y-m-d'),
                        'fk_branchID' => $branchID,
                        'status'=> 'pending',
                        'employee_remark' => $params['reason'],
                        'document_file' => $params['file']
                    );
                    if ($data = $this->Common_model->data_insert('staff_leave_request', $insert_array)) {
                        $leave = array(
                            'staff_id' => $staffID,
                            'leave_type_id' =>$params['leave_type']
                        );
                        if($this->Common_model->data_insert('staff_leave_details', $leave))
                        {
                            http_response_code('200');
                            $arr = array('Status' => "Success",'data' => $data,"msg" => "leave  added Successfully");
                        }else{
                            $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
                        }
                    } else {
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

    public function leaveTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $header= $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $branchID = $jwtData['branchID'];
                $staffID = $jwtData['ID'];
                $totalRows = $this->HumanResource_model->fetchleaveapplytables($branchID,$staffID); 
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
                        if($data = $this->HumanResource_model->fetchleaveapplytables($branchID,$staffID,$offset,$perPage))
                        {    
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

    
}
?>
