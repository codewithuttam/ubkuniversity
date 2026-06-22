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
class Category extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('StoreModel');
        $this->load->model('CommonModel');
        $this->load->helper('main_helper');
        $this->load->helper('data_fetch_helper');
    }

    public function addcategory()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $params   = $this->getJsonBody();
            if (empty($params['name'])) {
                $this->response(400, REQUIRED_FIELD);
            }
            $insert_array = array(
                'name' => $params['name'],
                'description' => $params['description'],
                'fk_branchID' => $branchID
            );
            if ($id = $this->CommonModel->data_insert('storecategory', $insert_array)) {
                $insert_array['id'] = $id;
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $insert_array, "msg" => "Category added Successfully");
            } else {
                http_response_code('200');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
    }

    public function editcategory()
    {
        $this->validateRequest('POST');
        try {
            $this->getJwtData();
            $params   = $this->getJsonBody();
            if (empty($params['name'])) {
                $this->response(400, REQUIRED_FIELD);
            }
            $data = array(
                'name' => $params['name'],
                'description' => $params['description'],
            );
            if ($this->CommonModel->data_update('storecategory', $data, array('id' => $params['id']))) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => [$data]);
            } else {
                http_response_code('400');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
    }

    public function removecategory(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->getJwtData();
            if ($data = $this->CommonModel->data_remove('storecategory', array('id' => $id))) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data, "msg" => "Category removed Successfully");
            } else {
                http_response_code('500');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
    }

    public function categoryDropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $data = $this->CommonModel->getdropdown('storecategory', $branchID, 'id', 'name');
            http_response_code('200');
            echo  json_encode($data);
        } catch (Exception $e) {
            http_response_code(400);
            echo json_encode(array('status' => false, 'message' => $e->getMessage()));
        }
    }
    public function subcategoryDropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $category_id = $this->input->get('category_id');
            $branchID = $jwtData['branchID'];
            $data = $this->CommonModel->commonDropdown('storesubcategory', array('category_id' => $category_id, 'fk_branchID' => $branchID), 'id  as value,name as label ');
            http_response_code('200');
            echo  json_encode($data);
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => $e->getMessage()));
            return;
        }
    }

    public function fetchcategorybyid()
    {
        $this->validateRequest('GET');
        $id = $this->input->get('id');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $data = $this->CommonModel->fetch_all_table_new('storecategory', array('id' => $id, 'fk_branchID' => $branchID));
            http_response_code('200');
            echo json_encode($data);
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => $e->getMessage()));
        }
    }
    public function fetchcategorytable()
    {
        $this->validateRequest('GET');
        try {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $arr = withpagination('storecategory', array("fk_branchID" => $branchID), $page, $perPage);
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
    }

    public function addsubcategory()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $params   = $this->getJsonBody();
            $branchID = $jwtData['branchID'];
            if (empty($params['name'])) {
                $this->response(400, REQUIRED_FIELD);
            }
            $insert_array = array(
                'category_id' => $params['category_id'],
                'name' => $params['name'],
                'description' => $params['description'],
                'img' => $params['img'],
                'status' => $params['status'],
                'fk_branchID' => $branchID
            );
            if ($data = $this->CommonModel->data_insert('storesubcategory', $insert_array)) {
                $insert_array['id'] = $data;
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $insert_array, "msg" => "Sub category added Successfully");
            } else {
                http_response_code('500');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }

        echo json_encode($arr);
    }

    public function editsubcategory()
    {
        $this->validateRequest('POST');
        try {
            $this->getJwtData();
            $params   = $this->getJsonBody();
            $id = $params['id'];
            if (empty($params['name'])) {
                $this->response(400, REQUIRED_FIELD);
            }
            $set_array = array(
                'category_id' => $params['category_id'],
                'name' => $params['name'],
                'description' => $params['description'],
                'img' => $params['img'],
            );
            if ($this->CommonModel->data_update('storesubcategory', $set_array, array('id' => $id))) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => [$set_array], "msg" => "Sub category type updated Successfully");
            } else {
                http_response_code('500');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
    }

    public function removesubcategory(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->getJwtData();
            if ($data = $this->CommonModel->data_remove('storesubcategory', array('id' => $id))) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data, "msg" => "Sub category removed Successfully");
            } else {
                http_response_code('500');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
    }
    public function fetchallsubcategory()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->CommonModel->getdropdown('storesubcategory', $branchID, 'id', 'name')) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                );
            } else {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
    }
    public function fetchsubcategorybyid()
    {
        $this->validateRequest('GET');
        try {
            $id = $this->input->get('id');
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->CommonModel->showalldata('storesubcategory', $id, $branchID)) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                );
            } else {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
    }

    public function fetchsubcategorytable()
    {
        $this->validateRequest('GET');
        try {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $arr = withpagination('storesubcategory', array("fk_branchID" => $branchID), $page, $perPage);
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
    }

    public function addunit()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $params = $this->getJsonBody();
            if (empty($params['name'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            }
            $branchID = $jwtData['branchID'];
            $insert_array = array(
                'name' => $params['name'],
                'description' => $params['description'],
                'fk_branchID' => $branchID
            );
            if ($data = $this->CommonModel->data_insert('unit', $insert_array)) {
                $insert_array['id'] = $data;
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $insert_array, "msg" => "Unit added Successfully");
            } else {
                http_response_code('500');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }

    public function editunit()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $this->input->post();
            $id = $params['id'];
            if (empty($params['name'])) {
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
                    $set_array = array(
                        'name' => $params['name'],
                        'description' => $params['description'],
                    );
                    if ($data = $this->CommonModel->data_update('unit', $set_array, array('id' => $id))) {
                        $insert_array['id'] = $id;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $set_array, "msg" => "Unit updated Successfully");
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    return;
                }
            }
            echo json_encode($arr);
        }
    }

    public function removeunit($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->CommonModel->data_remove('unit', array('id' => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Unit removed Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function unitDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->CommonModel->getdropdown('unit', $branchID, 'id', 'name')) {
                    http_response_code('200');
                    echo json_encode($data);
                    return;
                } else {
                    http_response_code('400');
                    $arr = array();
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function fetchunitbyid()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->CommonModel->showalldata('unit', $id, $branchID)) {
                    http_response_code('200');
                    $arr = $data;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }
    }


    public function fetchunit()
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
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->CommonModel->getTotalRows("unit", $branchID);
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($totalRows > $perPage) {
                        $totalPages = ceil($totalRows / $perPage);
                    } else {
                        $totalPages = 1;
                    }
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($data = $this->CommonModel->fetchfrontofficetable('unit', $branchID, $offset, $perPage)) {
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
                return;
            }
            echo json_encode($arr);
        }
    }
}
