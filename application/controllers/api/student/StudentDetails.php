<?php
require_once APPPATH . '/libraries/CreatorJwt.php';

class StudentDetails extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('StudentModel');
        $this->load->model('CommonModel');
    }

    public function subjectlist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $studentID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
                if ($data = $this->StudentModel->studentsubjectlist($branchID, $studentID)) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        "msg" => "Subject Details"
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => "sorry please try again"
                    );
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
            return;
        }
    }

    public function studentLoginCredentialList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $classID = $this->input->get('class_id');
            $sectionID = $this->input->get('section_id');
            $keyword = $this->input->get('keyword');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $active_session = $jwtData['active_session'];
                $totalRows = $this->StudentModel->getstudentTotalRowsLoginCredentialList($branchID, $classID, $sectionID, $active_session,$keyword);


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
                        $header = $this->input->request_headers();
                        if ($data = $this->StudentModel->fetchstudentCredentialtable($branchID, $offset, $perPage, $classID, $sectionID, $active_session,$keyword)) {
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
                return;
            }
            echo json_encode($arr);
            return;
        }
    }

    public function editStudentLogInCredential()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $this->getJsonBody();
            if (empty($params)) {
                $params = $params = $this->getJsonBody();
            }
            if (empty($params['username'])) {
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
                    $username = trim($params['username']);
                    $insert_array = array(
                        'username' => $username,
                        'password' => $params['new_passwod']
                    );
                    $check_data = $this->CommonModel->fetch_all_table_RowCount('users', array('id !=' => $params['edit_id'], 'username' => $username));

                    if ($check_data == 0) {
                        if ($data = $this->CommonModel->data_update('users', $insert_array, array('id' => $params['edit_id']))) {
                            $insert_array['id'] = $data;
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Details Updated Successfully!");
                        } else {
                            http_response_code('500');
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                        }
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Username Already Exists! Try Another one!");
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    return;
                }
            }
            echo json_encode($arr);
            return;
        }
    }

    public function addstudentCategory()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $params = $this->getJsonBody();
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
                        'category' => $params['title'],
                    );
                    if ($data = $this->CommonModel->data_insert('categories', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "category added Successfully");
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
            return;
        }
    }

    public function editstudentCategory()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $params = $this->getJsonBody();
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
                        'category' => $params['title'],
                    );
                    if ($data = $this->CommonModel->data_update('categories', $insert_array, array('id' => $params['id']))) {
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Category updated Successfully");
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
            return;
        }
    }

    public function getstudentCategoryData()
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
                if ($data = $this->CommonModel->showalldata('categories', $id, $branchID)) {
                    http_response_code('200');
                    //$arr = array('Status' => "Success",'data' => $,"msg" => "visitor book");
                    echo json_encode($data);
                    return;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
            return;
        }
    }

    public function deletestudentCategory($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->CommonModel->data_remove('categories', array("id" => $id))) {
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
            return;
        }
    }

    public function studentCategoryTable()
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
                $totalRows = $this->CommonModel->getTotalRows("categories", $branchID);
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
                        if ($data = $this->CommonModel->fetchfrontofficetable('categories', $branchID, $offset, $perPage)) {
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
            return;
        }
    }
    public function getstudentDetailsById()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $student_id = $this->input->get('student_id');
                if ($studentDetails = $this->StudentModel->studentDetails($student_id)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "data" => $studentDetails);
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", "data" => []);
                }
                echo json_encode($arr);
                return;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
        }
    }
}
