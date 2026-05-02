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
class Staffpayrole extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('HumanResourceModel');
        $this->load->model('AttendaceModel');
        $this->load->model('StaffModel');
        $this->load->model('CommonModel');
        $this->load->model('BranchModel');
        $this->load->helper('main_helper');
    }
    public function getRoledropdownforBranch()
        {
             $this->validateRequest('GET');
                $header= $this->input->request_headers();
                try {
                  $jwtData = $this->getJwtData();
                    $branchID = $jwtData['branchID'];

                        if ($data = $this->BranchModel->getroletabelforBranch($branchID)) {
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => $data);
                            echo json_encode($arr); exit;
                        } else {
                            http_response_code('400');
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                        }
                    echo json_encode($arr);exit;
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                    exit;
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
                  $jwtData = $this->getJwtData();
                    $branchID = $jwtData['branchID'];
                    $totalRows = $this->StaffModel->getTotalRowsofstaff($branchID,$RoleID); 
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
                            if($data = $this->StaffModel->fetchstafftable($branchID,$offset,$perPage,$RoleID)){    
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
