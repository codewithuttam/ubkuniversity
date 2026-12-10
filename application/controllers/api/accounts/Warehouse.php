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
class Warehouse extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('StoreModel');
        $this->load->model('CommonModel');
        $this->load->helper('main_helper');
    }

    public function add()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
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
                $addWareHouse = array(
                    'title' => $this->input->post('title'),
                    'description' => $this->input->post('description'),
                    'fk_branchID ' => $branchID,
                );
                if ($this->CommonModel->data_insert('warehouse', $addWareHouse)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [$addWareHouse], "msg" => "Warehouse Added");
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "Failed", 'data' => []);
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => $e->getMessage()));
            }
        }
    }

    public function list()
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
                $totalRows = $this->CommonModel->getTotalRows("warehouse", $branchID);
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
                        $header = $this->input->request_headers();

                        if ($data = $this->CommonModel->fetchfrontofficetable('warehouse', $branchID, $offset, $perPage)) {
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
               $this->response(401, $e->getMessage());
            }
            echo json_encode($arr);
        }
    }

    public function edit()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->getJsonBody();
            $id = $params['id'];
            if (empty($params['title']) && empty($params['id'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    $set_array = array(
                        'title' => $this->input->post('title'),
                        'description' => $this->input->post('description'),
                    );
                    if ($this->CommonModel->data_update('warehouse', $set_array, array('id' => $id))) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$set_array], "msg" => "Sub category type updated Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                }
            }
            echo json_encode($arr);
        }
    }

    public function fetchbyid()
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
                if ($data = $this->CommonModel->fetch_all_table_new('warehouse', array('id' => $id, 'fk_branchID' => $branchID))) {
                    http_response_code('200');
                    echo json_encode($data);
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                    echo json_encode($arr);
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            }
            
        }
    }

    public function remove($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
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
                // A warehouse made for a university store (M10) stays while the store exists.
                require_once APPPATH . 'helpers/university_usage_helper.php';
                if (university_uses_warehouse($this->db, (int) $id)) {
                    http_response_code('409');
                    echo json_encode(array('Status' => "Failed", 'data' => [], "msg" => 'This warehouse belongs to a university store and cannot be deleted.'));
                    return;
                }
                if ($data = $this->CommonModel->data_remove('warehouse', array('id' => $id, 'fk_branchID' => $branchID))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Sub category removed Successfully");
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
    }
}


