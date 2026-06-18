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
                try {
                  $jwtData = $this->getJwtData();
                    $branchID = $jwtData['branchID'];

                        if ($data = $this->BranchModel->getroletabelforBranch($branchID)) {
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => $data);
                            echo json_encode($arr);
                            return;
                        } else {
                            http_response_code('400');
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                        }
                    echo json_encode($arr);
                    return;
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                    return;
                }
            
        }
        public function staffsearchbyRole()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                return;
            } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $roleID = $this->input->get('role_id');
                try {
                  $jwtData = $this->getJwtData();
                    $branchID = $jwtData['branchID'];
                    $totalRows = $this->StaffModel->getTotalRowsofstaff($branchID,$roleID);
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
                            if($data = $this->StaffModel->fetchstafftable($branchID,$offset,$perPage,$roleID)){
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
                    return;
                }
                echo json_encode($arr);
                return;
            }
        }
}
