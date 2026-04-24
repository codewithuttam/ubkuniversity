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

class HumanResource extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('HumanResource_model');
        $this->load->model('Attendace_model');
        $this->load->model('Staff_model');
        $this->load->model('Common_model');
        $this->load->helper('main_helper');
        $this->load->helper('payrole_helper');
    }
    //--------------------------------------------DESIGNATION--------------------------------------------------//
    public function adddesignation()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $_POST;
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'fk_branchID' => $branchID,
                        'designation' => $params['title'],
                    );
                    if ($data = $this->Common_model->data_insert('staff_designation', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "staff designation added Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }

    public function editdesignation()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $_POST;
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'designation' => $params['title'],
                    );
                    if ($data = $this->Common_model->data_update('staff_designation', $insert_array, array('id' => $params['id']))) {
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Designation updated Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }

    public function designationShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->showalldata('staff_designation', $id, $branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function deletedesignation($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('staff_designation', array("id" => $id))) {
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

    public function designationDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->getdropdown('staff_designation', $branchID, 'id', 'designation')) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array();
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function designationTable()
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
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Common_model->getTotalRows("staff_designation", $branchID);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($data = $this->Common_model->fetchfrontofficetable('staff_designation', $branchID, $offset, $perPage)) {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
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
    //--------------------------------------------DEPARTMENT------------------------------------------------//
    public function adddepartment()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            //$params   = json_decode(file_get_contents('php://input'), true);
            $params = $_POST;
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'fk_branchID' => $branchID,
                        'department_name' => $params['title'],
                        'is_active' => 'yes'
                    );
                    if ($data = $this->Common_model->data_insert('department', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $insert_array, "msg" => "Department added Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }

    public function departmenttypeTable()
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
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Common_model->getTotalRows("department", $branchID);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {

                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($data = $this->Common_model->fetchfrontofficetable('department', $branchID, $offset, $perPage)) {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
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
    public function editdepartment()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $_POST;
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $insert_array = array(
                        'department_name' => $params['title'],
                    );
                    if ($data = $this->Common_model->data_update('department', $insert_array, array('id' => $params['id']))) {
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Department updated Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }

    public function deletedepartment($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('department', array("id" => $id))) {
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

    public function departmentDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->getdropdown('department', $branchID, 'id', 'department_name')) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array();
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function departmentShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->showalldata('department', $id, $branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    //--------------------------------------------LEAVE TYPE------------------------------------------------------//
    public function addleavetype()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $_POST;
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'fk_branchID' => $branchID,
                        'type' => $params['title'],
                        'is_active' => 'yes'
                    );
                    if ($data = $this->Common_model->data_insert('leave_types', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $insert_array, "msg" => "leave type  added Successfully");
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }

    public function editleavetype()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $_POST;
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'type' => $params['title']
                    );
                    if ($data = $this->Common_model->data_update('leave_types', $insert_array, array('id' => $params['id']))) {
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        echo json_encode([$insert_array]);
                        exit;
                        //$arr = array('Status' => "Success",'data' => $insert_array,"msg" => "Leave type updated Successfully");
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }

    public function LeavetypeTable()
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
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Common_model->getTotalRows("leave_types", $branchID);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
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
                        $header = $this->input->request_headers();
                        if ($data = $this->Common_model->fetchfrontofficetable('leave_types', $branchID, $offset, $perPage)) {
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
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function deleteleavetype($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('leave_types', array("id" => $id))) {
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

    public function leavetypeShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->showalldata('leave_types', $id, $branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                    echo json_encode($arr);
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function leavetypeDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->getdropdown('leave_types', $branchID, 'id', 'type')) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    //------------------------------------APPLY LEAVE--------------------------------------------//
    public function applyLeave()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $_POST;
            if (empty($params['apply_date']) || empty($params['leave_type']) || empty($params['to_date']) || empty($params['from_date'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $datetime1 = new DateTime($params['from_date']);
                    $datetime2 = new DateTime($params['to_date']);
                    $interval = $datetime1->diff($datetime2);
                    $total_days = $interval->days + 1;
                    $staff_id = $this->input->post('staffID');
                    $insert_array = array(
                        'staff_id' =>$staff_id,
                        'leave_type_id' => $params['leave_type'],
                        'leave_from' => $params['from_date'],
                        'leave_to' => $params['to_date'],
                        'leave_days' => $total_days,
                        'date' => $params['apply_date'],
                        'fk_branchID' => $branchID,
                        'status' => 'pending',
                        'employee_remark' => $params['reason'],
                        'document_file' => $params['file']
                    );
                    if ($data = $this->Common_model->data_insert('staff_leave_request', $insert_array)) {
                        $leave = array(
                            'staff_id' => 100,
                            'leave_type_id' => $params['leave_type']
                        );
                        if ($this->Common_model->data_insert('staff_leave_details', $leave)) {
                            $arr = array('Status' => "Success", 'data' => $data, "msg" => "leave  added Successfully");
                        } else {
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                        }
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }

    // public function deleteLeaveRequest()
    // {
    //     $method = $this->input->server('REQUEST_METHOD');
    //     if ($method != 'DELETE') {
    //         echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
    //     } else {
    //         $header= $this->input->request_headers();
    //         try{    
    //             $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
    //             if($data = $this->Common_model->data_remove('leave_types',array("id" => $id))){
    //                 http_response_code('200');
    //                 $arr= array('Status'=>"Success",'data'=>$data,"msg"=>"Data deleted Successfully");
    //             }else{
    //                 http_response_code('500');
    //                 $arr= array('Status'=>"Failed",'data'=>[],"msg"=>"sorry please try again");
    //             }
    //         }
    //         catch (Exception $e)
    //         {
    //             http_response_code('401');
    //             echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
    //         }
    //         echo json_encode($arr);
    //     }
    // }
    public function LeaveTable()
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
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Common_model->getTotalRows("staff_leave_request", $branchID);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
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
                        $header = $this->input->request_headers();
                        if ($data = $this->HumanResource_model->fetchleaveapplytables($branchID, $offset, $perPage)) {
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
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function leaverequestTable()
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
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Common_model->getTotalRows("staff_leave_request", $branchID);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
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
                        $header = $this->input->request_headers();
                        if ($data = $this->HumanResource_model->fetchleaverequesttables($branchID, $offset, $perPage)) {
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
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function approveleaveRequest()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            // $params   = json_decode(file_get_contents('php://input'), true);
            $params = $_POST;
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $insert_array = array(
                    'status' => $params['status']
                );
                if ($data = $this->Common_model->data_update('staff_leave_request', $insert_array, array("id" => $params['id']))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "leave  added Successfully");
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    //-----------------------------------PAYROLE---------------------------------------------//

    public function getpayrolebyRole()
    {
        $payrole_helper = new Payrole_helper();

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $role = $this->input->get('role');
                $year = $this->input->get('year');
                $month = $this->input->get('month');
                $year_month = $year . '-' . $month;
                $session = $this->input->get('session');
                $curDateMonth = date("Y-m");

                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $staffdata = $this->HumanResource_model->getstaffpayrolllist($role, $branchID, $year_month);
                if (empty($staffdata)) {
                    $arr = array();
                } else {
                    //$payroleDetails = array();
                    foreach ($staffdata as $key=> $val) {
                        if($payrole_helper->getStaffPayroleByMonth($month, $year, $val['id'], $session, $branchID))
                        {
                            $staffdata[$key]['status']='paid';

                        }else{
                            $staffdata[$key]['status']='due';
                        }
                    }
                    http_response_code('200');
                    echo json_encode($staffdata);
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getpayrollbyID()
    {
        $payrole_helper = new Payrole_helper();

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('staff_id');
            $year   = $this->input->get('year');
            $month   = $this->input->get('month');
            $sessionID  = $this->input->get('session_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->HumanResource_model->getstaffpayrolldetails($id, $branchID, $year, $month)) {
                    $data[0]['allallowence'] = $this->HumanResource_model->getstaffAllowenece($id, $branchID);
                    $data[0]['deduction'] = $this->HumanResource_model->getstaffdeduction($id, $branchID);
                    $leave = $this->HumanResource_model->stafftotalLeave($id, $branchID, $year, $month);
                    $staffPayroleDetails = $payrole_helper->getStaffPayrole($month, $year, $id, $sessionID, $branchID);
                    $children = array();
                    if ($staffPayroleDetails) {
                        $children['Net_amount'] = $staffPayroleDetails['basic_salary'];
                        $children['late_absent'] = $staffPayroleDetails['Total_Late_Absent'];
                        $children['absent'] = $staffPayroleDetails['no_of_absent'];
                        $children['half_day'] = $staffPayroleDetails['total_half_day'];
                        $children['late'] = $staffPayroleDetails['total_late_day'];
                        $children['Total_Fullday_Working'] = $staffPayroleDetails['Total_Fullday_Working'];
                        $children['Total_Fullday_Salary'] = $staffPayroleDetails['Total_Fullday_Salary'];
                        $children['Total_halfday_Salary'] = $staffPayroleDetails['Total_halfday_Salary'];
                        $children['Total_overtime_Salary'] = $staffPayroleDetails['Total_overtime_Salary'];
                        $children['Total_Payable_Amount'] = $staffPayroleDetails['Total_Payable_Amount'];
                    }
                    $data[0]['leave'] = $leave;

                    $data[0]['childern'] = $children;
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function generatePayslip()
    {
        //echo 1111;exit;
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
        
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $postData   = json_decode(file_get_contents('php://input'), true);
                    
                    
                    $params = $postData['arg'];
                   //echo json_encode($params);exit;
                
                if (empty($params['id']) || empty($params['Total_Payable_Amount']) || empty($params['year']) || empty($params['month'])) {
                    http_response_code('200');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    echo json_encode($arr);
                    exit;
                }
                $monthName = date('m',strtotime($params['month']));
                //echo $nmonth; exit;
                 $payroll_dedection= isset($params['payroll_dedection']) ? $params['payroll_dedection'] : 0;
                 $absent_deduction =isset($params['Total_absent_dedection']) ? $params['Total_absent_dedection'] : 0;
                 $total_absent =isset($params['no_of_absent']) ? $params['no_of_absent'] : 0;
                 $TotalFulldayWorking =isset($params['Total_Fullday_Working']) ? $params['Total_Fullday_Working'] : 0;
            
                
                 $insert_array = array(
                    'fk_branchID' => $branchID,
                    'staff_id' => $params['id'],
                    'total_absent' => $total_absent,
                    'absent_deducion' => $absent_deduction,
                    'total_deduction' => $payroll_dedection + $absent_deduction,
                    'total_fullday_working' => $TotalFulldayWorking,
                    'net_salary' => $params['net_amount'],
                    'Total_Payable_Amount' => $params['Total_Payable_Amount'],
                    'basic' => $params['basic_salary'],
                    'status' => 'paid',
                    'month' => $monthName,
                    'year' => $params['year'],
                    'payment_mode' => $params['payment_type'],
                    'payment_date' => date('Y-m-d'),
                    'note' => $params['notes']
                );
                //print_r($insert_array);exit;
                $expense_head = $this->HumanResource_model->getexpenseHead($branchID);
                $voucher = voucherNumber($branchID);
                $invoice = voucherNumber($branchID);
                $expense_data = array(
                    'fk_branchID' => $branchID,
                    'exp_head_id' => $expense_head,
                    'name' => 'Staff Salary',
                    'fk_vendor_id' => '0',
                    'invoice_no' => $invoice,
                    'voucher_number' => $voucher,
                    'payment_mode' => $params['payment_type'],
                    'date' => date('Y-m-d'),
                    'note' => $params['notes'],
                    'amount' => $params['Total_Payable_Amount'],
                    'documents' => '',
                    'is_active' => 'yes'
                );
                $receiptID = transactionreceiptNumber($branchID);
                $transactionData = array(
                    'transaction_id' => $receiptID,
                    'transaction_amount' => $params['Total_Payable_Amount'],
                    'trans_type' => 'Debit',
                    'type' => $jwtData['role'],
                    'fk_branchID' => $branchID,
                    'remarks'=>'salary Payament  '.$params['full_name'],
                    'transaction_date' => date('Y-m-d')
                );
                if ($this->HumanResource_model->addtopayslip($insert_array, $expense_data, $transactionData, $params['month'])) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Payment  Successfully Done");
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function monthlyPayRolereport()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $data = array();
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $role = $this->input->get('role');
                $year = $this->input->get('year');
                $month = $this->input->get('month');
                if ($data = $this->HumanResource_model->getmonthlypayroleReport($role, $branchID, $month, $year)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [$data], "msg" => "Monthly payrole report", 'pagination' => array('current_page' => 1, 'total_pages' => 1, 'total_rows' => 1));
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getStaffPayroleByStaffID()
    {
        $payrole_helper = new Payrole_helper();

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('staff_id');
            $academy_session_id  = $this->input->get('session_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                //print_r($jwtData);exit;
                $session_details = $this->Common_model->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
                $session_start = $session_details[0]['start_date'];
                $staffDetails = $this->Common_model->fetch_all_table_new('staff', array('id' => $id));
                if(empty($staffDetails)){
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No Staff Present");
                    http_response_code('200');
                    echo json_encode($arr);
                    exit;
                } 
                $joiningYearMonth = date('Y-m', strtotime($staffDetails[0]['date_of_joining']));
                $sessionYearMonth = date('Y-m', strtotime($session_start));
                
                if ($joiningYearMonth >= $sessionYearMonth) {
                    $session_start = $staffDetails[0]['date_of_joining'];
                } 
                $today_date = new DateTime();
                $end_date = new DateTime($session_start);

                $interval = new DateInterval('P1M');
                $period = new DatePeriod($end_date, $interval, $today_date);
                $staffpayRole = [];
                foreach ($period as $date) {
                    $year = $date->format('Y');
                    $month = $date->format('m');
                    $payrole = $payrole_helper->getStaffPayrole($month, $year, $id, $academy_session_id, $branchID);
                    array_push($staffpayRole,$payrole);
                }
                http_response_code('200');
                echo json_encode($staffpayRole);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function payslip()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
                $params = json_decode(file_get_contents('php://input'), true);
                $payslipId =$params['payslipId'];
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $receipt_info = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                if($payslip_data= $this->HumanResource_model->payslip($payslipId))
                {   
                    $payslip_data[0]['allowances']=$this->Common_model->fetch_all_table_new('staff_payroll_breakup',array('fk_staff_payslip_id'=>$payslipId,'type'=>'Allowances'));
                
                    $payslip_data[0]['Dedection']=$this->Common_model->fetch_all_table_new('staff_payroll_breakup',array('fk_staff_payslip_id'=>$payslipId,'type'=>'Dedection'))  ;
                }

                http_response_code('200');
                $arr = array('Status' => "Success",'data'=>$payslip_data,'receipt_info' => $receipt_info);
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
}
