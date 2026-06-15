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
class FeesCollection extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        header('Content-Type: application/json');
        $this->load->model('FeesCollectionModel');
        $this->load->model('AcademyModel');
        $this->load->model('CommonModel');
    }

    //----------------------------------------FeesType-------------------------------------------//
    public function addfeestype()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $this->getJsonBody();
            if (empty($params['name']) || empty($params['duration'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if (isset($jwtData['role']) && $jwtData['role'] === 'school') {
                        $branchID = $jwtData['ID'];
                    } else {
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'type' => $params['name'],
                        'fees_duration' => $params['duration'],
                        'extra_curricular_activity' => $params['extra_curricular_activity'] ?? '',
                        'code' => $params['code'] ?? '',
                        'description' => $params['description'] ?? '',
                        'fk_branchID' => $branchID,
                        'fk_subject_id' => $params['subject'] ?? 0,
                        'is_active' => 'yes'
                    );
                    if ($data = $this->CommonModel->data_insert('feetype', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $insert_array, "msg" => "Fees type added Successfully");
                    } else {
                        http_response_code('500');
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

    public function editfeesType()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $this->getJsonBody();
            if (empty($params)) {
                $params = (array) $this->input->post();
            }
            $id = (int) ($params['id'] ?? 0);
            if ($id <= 0 || empty($params['name']) || empty($params['duration'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    $insert_array = array(
                        'type' => $params['name'],
                        'fees_duration' => $params['duration'],
                        'code' => $params['code'] ?? '',
                        'description' => $params['description'] ?? '',
                    );
                    if ($this->CommonModel->data_update('feetype', $insert_array, array('id' => $id))) {
                        $insert_array['id'] = $id;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Fees type updated Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                    return;
                }
            }
            echo json_encode($arr);
        }
    }

    public function feesTypeShowdata()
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
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->CommonModel->showalldata('feetype', $id, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function deletefeesType($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params = $this->getJsonBody();
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->CommonModel->data_remove('feetype', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => NO_DATA_FOUND);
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

    public function feesTypeDropdown()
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
                if ($data = $this->FeesCollectionModel->getfeestype($branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    return;
                } else {
                    http_response_code('500');
                    $arr = array();
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function feesTypeTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $all = $this->input->get('all');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if (($jwtData['role'] ?? '') == 'school') {
                    $branchID = (int) ($jwtData['ID'] ?? 0);
                } else {
                    $branchID = (int) ($jwtData['branchID'] ?? 0);
                }
                if (isset($all) && $all == 'YES') {
                    if ($data = $this->CommonModel->fetchfrontofficeAllDdata('feetype', $branchID)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $data,);
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => NO_DATA_FOUND
                        );
                    }
                    echo json_encode($arr);
                    return;
                } else {
                    $totalRows = $this->CommonModel->getTotalRows("feetype", $branchID);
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
                            if ($data = $this->CommonModel->fetchfrontofficetable('feetype', $branchID, $offset, $perPage)) {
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
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function feestypeDuration()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $this->getJsonBody();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->FeesCollectionModel->durationdata($params['id'])) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }
    //--------------------------------------FEES MASTER-------------------------------------------//
    public function addfeesMaster()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $this->input->post();
            if (empty($params['class_id']) || empty($params['feetype_id'])) {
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
                        'class_id' => $params['class_id'],
                        'fk_branchID' => $branchID,
                        'is_active'   => 'yes',
                        'feetype_id' => $params['feetype_id'],
                        'fees_group_id' => $params['fees_group'],
                        'caragory_id' => $params['caragory_id'],
                        'duration' => $params['duration'],
                        'extra_curricular_activity' => $params['extra_curricular_activity'],
                        'session_id' => $params['session_id'],
                        'due_date' => $params['date'],
                        'amount'   =>  $params['amount'],
                    );
                    if ($this->CommonModel->data_insert('fee_groups_feetype', $insert_array)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $insert_array, "msg" => "Fees master added Successfully");
                    } else {
                        http_response_code('500');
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

    public function editfeesMaster()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $this->input->post();
            $id  = $params['id'];

            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);

                $insert_array = array(
                    'due_date' => $params['date'],
                    'amount'   =>  $params['amount']
                );

                if ($this->CommonModel->data_update('fee_groups_feetype', $insert_array, array('id' => $id))) {
                    $insert_array['id'] = $id;
                    $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Fees master updated Successfully");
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

    public function feesMasterShowdata()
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
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->CommonModel->showalldata('fee_groups_feetype', $id, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees type data");
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function deletefeesMaster($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->CommonModel->data_remove('fee_groups_feetype', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function feesmasterTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $class = $this->input->get('class_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $active_session = $jwtData['active_session'];
                if (empty($class) || $class == 0) {
                    $arr = array('Status' => "Success", "msg" => REQUIRED_FIELD);
                } else {

                    $student_category = $this->FeesCollectionModel->student_category($branchID, $class);
                    foreach ($student_category as $key => $category) {
                        $data = $this->FeesCollectionModel->fetchFeesmasterAllDdata($branchID, $category['student_cat_id'], $class, $active_session);
                        $student_category[$key]["child"] = $data;
                    }
                    http_response_code(200);
                    echo json_encode($student_category);
                    return;
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }
    }
    public function extraCurricularActivitiesFess()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $student_id = $this->input->get('student_id');
            $class = $this->input->get('class_id');
            $student_cat_id = $this->input->get('category_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $active_session = $jwtData['active_session'];
                if (empty($student_id) || $student_id == 0) {
                    $arr = array('Status' => "Success", "msg" => REQUIRED_FIELD);
                } else {
                    $data = $this->FeesCollectionModel->extraCurricularActivitiesFess($branchID, $class, $active_session, $student_cat_id);
                    $assigned_data = $this->CommonModel->fetch_all_table_new('assign_extracurricular', array('fk_student_id' => $student_id));
                    http_response_code(200);
                    $arr = array('data' => $data, 'assigned_data' => $assigned_data);
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
        }
    }
    public function extracurricularFees()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $active_session = $jwtData['active_session'];
                $student_id = $this->input->post('student_id');
                $fee_groups_feetype_id = $this->input->post('fee_groups_feetype_id');
                if (empty($student_id) || $student_id == 0) {
                    $arr = array('Status' => "Success", "msg" => REQUIRED_FIELD);
                } else {
                    if ($this->FeesCollectionModel->extracurricularFees($student_id, $fee_groups_feetype_id, $active_session)) {
                        http_response_code(200);
                        $arr = array('Status' => "Success", "msg" => " Assigned Successfully");
                    } else {

                        $arr = array('Status' => "failed", "msg" => "!ohh someting Went Wrong");
                    }
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
        }
    }

    //-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_FEES DISCOUNT-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-_-//
    public function addfeesdiscount()
    {
        $responseCode = null;
        $responseBody = null;

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            $responseBody = array('status' => 400, 'message' => BAD_REQUEST);
        } else {
            $header = $this->input->request_headers();
            $params = $this->input->post();
            $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
            if ($auth === '') {
                $responseCode = 401;
                $responseBody = array("status" => false, "message" => "Authorization header missing");
            } else {
                $name_raw = isset($params['name']) ? $params['name'] : '';
                $code_raw = isset($params['code']) ? $params['code'] : '';
                $amount_raw = isset($params['amount']) ? $params['amount'] : null;
                $session_raw = isset($params['session_id']) ? $params['session_id'] : 0;
                $name = is_string($name_raw) ? trim($name_raw) : '';
                if (strlen($name) > 100) {
                    $name = substr($name, 0, 100);
                }
                $code = is_string($code_raw) ? trim($code_raw) : '';
                if (strlen($code) > 32) {
                    $code = substr($code, 0, 32);
                }
                $amount = is_numeric($amount_raw) ? floatval($amount_raw) : -1;
                if ($amount < 0) {
                    $amount = -1;
                }
                $session_id = is_numeric($session_raw) ? intval($session_raw) : 0;
                $description_raw = isset($params['description']) ? $params['description'] : '';
                $description = is_string($description_raw) ? trim($description_raw) : '';
                if (strlen($description) > 2000) {
                    $description = substr($description, 0, 2000);
                }

                if ($code !== '' && !preg_match('/^[A-Za-z0-9_-]+$/', $code)) {
                    $responseCode = 400;
                    $responseBody = array('Status' => "Failed", 'data' => [], "msg" => "invalid code");
                } elseif ($name === '' || $amount < 0 || $code === '') {
                    $responseBody = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
                } else {
                    try {
                        $jwtData = $this->objOfJwt->DecodeToken($auth);
                        if ($jwtData['role'] == 'school') {
                            $branchID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                        } else {
                            $branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
                        }

                        if ($branchID <= 0) {
                            $responseCode = 400;
                            $responseBody = array("status" => false, "message" => "invalid branch id");
                        } else {
                            $insert_array = array(
                                'name' => $name,
                                'code' => $code,
                                'description' => $description,
                                'amount' => $amount,
                                'is_active' => 'yes',
                                'session_id' => $session_id,
                                'fk_branchID' => $branchID
                            );
                            if ($data = $this->CommonModel->data_insert('fees_discounts', $insert_array)) {
                                $insert_array['id'] = $data;
                                $responseCode = 200;
                                $responseBody = array('Status' => "Success", 'data' => $insert_array, "msg" => "Fees discount added Successfully");
                            } else {
                                $responseBody = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                            }
                        }
                    } catch (Exception $e) {
                        $responseCode = 401;
                        $responseBody = array("status" => false, "message" => $e->getMessage());
                    }
                }
            }
        }

        if ($responseCode !== null) {
            http_response_code($responseCode);
        }
        echo json_encode($responseBody);
        return;
    }
    public function editfeesdiscount()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $this->input->post();
            $id = $params['id'];
            if (empty($params['name']) || empty($params['amount']) || empty($params['code'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    $set_array = array(
                        'name' => $params['name'],
                        'code' => $params['code'],
                        'description' => $params['description'],
                        'session_id' => $params['session_id'],
                        'amount' => $params['amount'],
                    );
                    if ($this->CommonModel->data_update('fees_discounts', $set_array, array('id' => $id))) {
                        $set_array['id'] = $id;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$set_array], "msg" => "Fees type updated Successfully");
                    } else {
                        http_response_code('500');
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
    public function deletefeesdiscount($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($this->CommonModel->data_remove('fees_discounts', array('id' => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "msg" => "Fees discount removed Successfully");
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
    public function fetchfeesdiscount()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $all = $this->input->get('all');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if (isset($all) && $all == 'YES') {
                    if ($data = $this->CommonModel->fetchfrontofficeAllDdata('fees_discounts', $branchID)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $data,);
                    } else {
                        http_response_code('500');
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => NO_DATA_FOUND
                        );
                    }
                    echo json_encode($arr);
                    return;
                } else {
                    $totalRows = $this->FeesCollectionModel->fetchfeestotalRows($branchID);
                    if ($totalRows == 0) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                    } else {
                        $totalPages = ceil($totalRows / $perPage);
                        if ($page <= 0 || $page > $totalPages) {
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                        } else {
                            $offset = ($page - 1) * $perPage;
                            $header = $this->input->request_headers();
                            if ($data = $this->FeesCollectionModel->fetchfeesdiscountdata($branchID, $offset, $perPage)) {
                                http_response_code('200');
                                $arr = array(
                                    'Status' => "Success",
                                    'data' => $data,
                                    'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                                );
                            } else {
                                http_response_code('500');
                                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                            }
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
    public function fetchfeesdiscountbyid()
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
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->CommonModel->showalldata('fees_discounts', $id, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees discount data");
                } else {
                    http_response_code('500');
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
    public function feesdiscountDropdown()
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
                if ($data = $this->CommonModel->getdropdown('fees_discounts', $branchID, 'id', 'name')) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                    );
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
    //-------------------------------------FEES GROUP---------------------------------------------//
    public function addfeesgroup()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $_POST;
            if (empty($params['name'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $branchID = $jwtData['ID'];
                    } else {
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'name' => $params['name'],
                        'description' => $params['description'],
                        'fk_branchID' => $branchID,
                        'is_active'   => 'yes'
                    );
                    if ($data = $this->CommonModel->data_insert('fee_groups', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $insert_array, "msg" => "Fees group added Successfully");
                    } else {
                        http_response_code('500');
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

    public function editfeesgroup()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $_POST;
            $id      = $params['id'];
            if (empty($params['name'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                     $this->objOfJwt->DecodeToken($header['Authorization']);
                    $insert_array = array(
                        'name' => $params['name'],
                        'description' => $params['description'],
                    );
                    if ($this->CommonModel->data_update('fee_groups', $insert_array, array('id' => $id))) {
                        $insert_array['id'] = $id;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Feesgroup updated Successfully");
                    } else {
                        http_response_code('500');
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

    public function feesgroupShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['ID'];
                if ($data = $this->CommonModel->showalldata('fee_groups', $id, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees type data");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function deletefeesgroup($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                 $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->CommonModel->data_remove('fee_groups', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function feesgroupDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['ID'];
                if ($data = $this->CommonModel->getdropdown('fee_groups', $branchID, 'id', 'name')) {
                    http_response_code('200');
                    echo json_encode($data);
                    return;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function feesgroupTable()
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
                $branchID = $jwtData['ID'];
                $totalRows = $this->CommonModel->getTotalRows("fee_groups", $branchID);
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    $totalPages = ceil($totalRows / $perPage);
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                    } else {
                        $offset = ($page - 1) * $perPage;
                        $header = $this->input->request_headers();

                        if ($data = $this->CommonModel->fetchfrontofficetable('fee_groups', $branchID, $offset, $perPage)) {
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
