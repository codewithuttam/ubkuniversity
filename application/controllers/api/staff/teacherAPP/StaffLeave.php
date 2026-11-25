<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require_once APPPATH . '/libraries/CreatorJwt.php';
class StaffLeave extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('CommonModel');
        $this->load->model('HumanResourceModel');
        $this->load->model('StaffModel');
        $this->load->library('LeaveService');
    }

    public function leavetypeDropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->CommonModel->commonDropdown('leave_types', array("fk_branchID" => $branchID), "id as value,type as label")) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data);
            } else {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function staffleavetypelist()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $staffID = $jwtData['ID'];
            if ($data = $this->StaffModel->fetchleavetyperequest($staffID, $params['leave_type_id'])) {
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
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function staffLeaveblance()
    {
        try {
        $this->validateRequest('GET');
        $jwtData = $this->getJwtData();
        $branchID = (int) $jwtData['branchID'];
        $staffID = $jwtData['ID'];
        $year = (int) ( date('Y'));
        $items = $this->leaveservice->getLeaveBalance($branchID, $staffID, $year);
        $this->response(200, 'Leave balances fetched successfully.', ['items' => $items], []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }


    public function applyLeave()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $staffID    = $jwtData['ID'];
            $params   = $this->getJsonBody();
            if (empty($params['leave_type']) || empty($params['to_date']) || empty($params['from_date'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                $leaveData = array(
                    'leave_type_id'   => $params['leave_type'],
                    'leave_from'      => $params['from_date'],
                    'leave_to'        => $params['to_date'],
                    'employee_remark' => $params['reason'] ?? '',
                    'document_file'   => $params['file'] ?? ''
                );

                $result = $this->leaveservice->createLeaveRequest((int) $staffID, (int) $branchID, $leaveData);

                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $result, "msg" => "leave added Successfully");
            }
            echo json_encode($arr);
        } catch (InvalidArgumentException $e) {
            $arr = array('Status' => "Failed", 'data' => [], "msg" => $e->getMessage());
            echo json_encode($arr);
        } catch (RuntimeException $e) {
            $arr = array('Status' => "Failed", 'data' => [], "msg" => $e->getMessage());
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function leaveTable()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $staffID = $jwtData['ID'];
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $totalRows = $this->HumanResourceModel->fetchleaveapplytables($branchID, $staffID);
            $totalPages = ceil($totalRows / $perPage);
            if ($totalRows == 0) {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            } else {
                if ($page <= 0 || $page > $totalPages) {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => INVALID_PAGE_NUMBER
                    );
                } else {
                    $offset = ($page - 1) * $perPage;
                    if ($data = $this->HumanResourceModel->fetchleaveapplytables($branchID, $staffID, $offset, $perPage)) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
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
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
