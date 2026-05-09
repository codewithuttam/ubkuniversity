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

class SuperAdmin extends CI_Controller
{
    protected CreatorJwt $objOfJwt;
    protected SuperAdminModel $SuperAdminModel;
    protected CommonModel $CommonModel;
    protected BranchModel $BranchModel;
    protected AdminInvoiceModel $AdminInvoiceModel;

    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('SuperAdminModel');
        $this->load->model('CommonModel');
        $this->load->model('BranchModel');
        $this->load->model('AdminInvoiceModel');
        $this->load->helper('main_helper');
        $this->load->helper('Generate_pdf_helper');
        $this->load->helper('Email_helper');
        $this->load->helper('Number_to_words_helper');
    }
    public function Login()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $email = $params['email'];
            $password = $params['password'];

            if (empty($email)) {
                $arr = array('status' => 400, 'message' => 'please enter email');
            } elseif (empty($password)) {
                $arr = array('status' => 400, 'message' => 'please enter password');
            } else {

                if ($data = $this->SuperAdminModel->superadminLogin($email)) {
                    $storedHashedPassword = $data[0]['Password'];
                    $id = $data[0]['id'];
                    if (password_verify($password, $storedHashedPassword)) {
                        $tokenData['uniqueId'] = $email;
                        $tokenData['ID'] = $id;
                        $tokenData['role'] = 'superadmin';
                        $tokenData['timeStamp'] = Date('Y-m-d h:i:s');
                        $jwtToken = $this->objOfJwt->GenerateToken($tokenData);
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            'authToken' => $jwtToken,
                            "msg" => "Login Successful"
                        );
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => "Incorrect password"
                        );
                    }
                } else {

                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => "User not found"
                    );
                }
            }
            echo json_encode($arr);
        }
    }

    /* --------------- location dropdown ----------- */
    public function states()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] = 'superadmin') {
                    if ($states = $this->SuperAdminModel->fetch_all_as('states', 'id as value, name as label, country_id')) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $states);
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", "data" => []);
                    }
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "Unauthorized", "data" => []);
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    /* --------------- end ---------------------- */
    public function addAdmin()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $params = $this->input->post();
                if (empty($params['email_id']) || empty($params['password']) || empty($params['name'])) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $id = $jwtData['ID'];
                    $newpassword = password_hash($params['password'], PASSWORD_DEFAULT);
                    $userDetails = array(
                        'name' => $params['name'],
                        'company_name' => !empty($params['company_name']) ? $params['company_name'] : '',
                        'gstin' => !empty($params['gstin']) ? $params['gstin'] : '',
                        'email_id' => $params['email_id'],
                        'phone' => $params['phone'],
                        'location' => !empty($params['location']) ? $params['location'] : '',
                        'start_date' => !empty($params['start_date']) ? $params['start_date'] : '',
                        'note' => !empty($params['note']) ? $params['note'] : '',
                        'status' => $params['status'],
                        'admin_type' => $params['admin_type'],
                        'Password' => $newpassword,
                        'created_by' => $id,
                        'fk_state_id' => !empty($params['state_id']) ? $params['state_id'] : ''
                    );
                    if ($adminID = $this->SuperAdminModel->addAdmin($userDetails)) {
                        foreach ($params['permission'] as $permissionID) {
                            $permissionData = array(
                                'fk_admin_id' => $adminID,
                                'menu_id' => $permissionID,
                                'fk_superadmin_id' => $id
                            );
                            $this->CommonModel->data_insert('admin_permission', $permissionData);
                        }
                        $userDetails['id'] = $adminID;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $userDetails,
                            "msg" => "Admin Added Successfully"
                        );
                    } else {
                        http_response_code('400');
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => "User Already Exist"
                        );
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }
    public function admintable()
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
                $id = $jwtData['ID'];
                $totalRows = $this->CommonModel->fetch_all_table_RowCount('admin', array("created_by" => $id));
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
                        if ($data = $this->CommonModel->fetch_all_table_Pagination('admin', array("created_by" => $id), $perPage, $offset)) {
                            foreach ($data as &$course) {
                                $course['permission'] = array();
                                if ($permission = $this->SuperAdminModel->getadminPermissionwithValue($course['id'])) {
                                    $course['permission'] = $permission;
                                }
                            }
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            http_response_code('400');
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

    public function adminTableSchoolDetails()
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
                $id = $jwtData['ID'];
                $totalRows = $this->CommonModel->fetch_all_table_RowCount('admin', array("created_by" => $id));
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
                        if ($data = $this->CommonModel->fetch_all_table_Pagination('admin', array("created_by" => $id), $perPage, $offset)) {
                            foreach ($data as &$course) {
                                $course['total_student'] = 0;
                                if ($student_count = $this->SuperAdminModel->getSchoolDataByAdminId($course['id'])) {
                                    $course['total_student'] += $student_count;
                                }
                            }
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            http_response_code('400');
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
    public function getallAgentDetails()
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
                $id = $jwtData['ID'];
                $totalRows = $this->CommonModel->fetch_all_table_RowCount('admin', array("created_by" => $id, 'admin_type' => 'agent'));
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
                        if ($data = $this->CommonModel->fetch_all_table_Pagination('admin', array("created_by" => $id, 'admin_type' => 'agent'), $perPage, $offset)) {
                            foreach ($data as &$course) {
                                $course['total_student'] = 0;
                                if ($student_count = $this->SuperAdminModel->getSchoolDataByAdminId($course['id'])) {
                                    $course['total_student'] += $student_count;
                                }
                            }
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            http_response_code('400');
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


    public function getadmindata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $adminid = $jwtData['ID'];
                if ($data = $this->CommonModel->getdatabyID('admin', array("id" => $id, "created_by" => $adminid))) {
                    foreach ($data as &$course) {
                        $course['permission'] = array();
                        if ($permission = $this->SuperAdminModel->getadminPermission($id)) {
                            $course['permission'] = $permission;
                        }
                    }
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                    );
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function editadmin()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $params = $this->input->post();
                if (empty($params['email_id']) || empty($params['name'])) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $id = $jwtData['ID'];
                    $adminID = $params['id'];
                    //$newpassword = password_hash($params['password'], PASSWORD_DEFAULT);
                    $userDetails = array(
                        'name' => $params['name'],
                        'company_name' => !empty($params['company_name']) ? $params['company_name'] : '',
                        'gstin' => !empty($params['gstin']) ? $params['gstin'] : '',
                        'email_id' => $params['email_id'],
                        'phone' => $params['phone'],
                        'location' => !empty($params['location']) ? $params['location'] : '',
                        'start_date' => !empty($params['start_date']) ? $params['start_date'] : '',
                        'note' => !empty($params['note']) ? $params['note'] : '',
                        'admin_type' => $params['admin_type'],
                        'status' => $params['status'],
                        'fk_state_id' => !empty($params['state_id']) ? $params['state_id'] : ''
                    );
                    if ($data = $this->SuperAdminModel->updateadmin($userDetails, $adminID, $id)) {
                        $this->CommonModel->data_remove('admin_permission', array("fk_admin_id" => $adminID));
                        foreach ($params['permission'] as $permissionID) {
                            $permissionData = array(
                                'fk_admin_id' => $adminID,
                                'menu_id' => $permissionID
                            );
                            // print_r($permissionData);exit;
                            $this->CommonModel->data_insert('admin_permission', $permissionData);
                        }
                        $params['id'] = $adminID;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => [$params],
                            "msg" => "Admin Edited Successfully"
                        );
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Problem to give permission, please try again later");
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function updateadminstatus()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $this->input->post();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->SuperAdminModel->updatestatus($params['id'], $params['status'])) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Status updated successfully");
                } else {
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
    public function upload_logo()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            if ($_FILES['file']['name'] != '') {
                if (!is_dir('uploads/branch/logo/')) {
                    mkdir('uploads/branch/logo/', 0777);
                }
                $time = time();
                $config['upload_path'] = 'uploads/branch/logo/';
                $config['file_name'] = $time . $_FILES['file']['name'];
                $uploadfile = $config['file_name'];
                $config['allowed_types'] = 'gif|jpg|png|bmp|jpeg';
                $config['image_library'] = 'gd2';
                $config['overwrite'] = true;
                $config['encrypt_name'] = false;
                $config['remove_spaces'] = false;

                $this->load->library('upload', $config);

                if (!is_dir($config['upload_path'])) {
                    mkdir($config['upload_path'], 0777);
                }
                if (!$this->upload->do_upload('file')) {
                    echo 'error';
                } else {

                    $this->upload->initialize($config);

                    $source_image = realpath('uploads/branch/logo/' . $uploadfile);
                    $config['image_library']   = 'gd2';
                    $config['source_image']    = $source_image;
                    $config['create_thumb']    = true;
                    $config['maintain_ratio']  = false;
                    $config['new_image']       =    'uploads/branch/logo/' . $time . $_FILES['file']['name'];
                    $config['thumb_marker']    = '';
                }
                $arr = array(
                    'Status' => "Success",
                    'data' => $uploadfile,
                    "msg" => "photo added successfully"
                );
            } else {
                $arr = array(
                    'Status' => "Success",
                    'data' => [],
                    "msg" => "something is wrong"
                );
            }
            echo json_encode($arr);
        }
    }

    public function addService()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $name = $params['name'];
            if (empty($name)) {
                $arr = array(
                    'Status' => "failed",
                    'data' => [],
                    "msg" => REQUIRED_FIELD
                );
            } else {

                $header = $this->input->request_headers();
                try {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    $insert_array = array(
                        'service_name' => $name,
                    );
                    if ($data = $this->SuperAdminModel->common_insert('services', $insert_array)) {
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            "msg" => "Service added Successfully"
                        );
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => PLEASE_TRY_AGAIN
                        );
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
    public function fetchbranchtable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {

            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $table = 'branch';

            $totalRows = $this->SuperAdminModel->getTotalRows($table);
            $totalPages = ceil($totalRows / $perPage);

            if ($page <= 0 || $page > $totalPages) {
                $arr = array(
                    'Status' => "Failed",
                    'data' => [],
                    'msg' => INVALID_PAGE_NUMBER
                );
            } else {
                $offset = ($page - 1) * $perPage;

                $data = $this->SuperAdminModel->fetchalltable($table, $offset, $perPage);

                if ($data) {
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        'pagination' => array(
                            'current_page' => $page,
                            'total_pages' => $totalPages,
                            'total_rows' => $totalRows
                        )
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => NO_DATA_FOUND
                    );
                }
            }
            echo json_encode($arr);
        }
    }

    public function roleslist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->SuperAdminModel->fetchroledropdown()) {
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

    public function roleslistfosuperadmin()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->SuperAdminModel->fetchroledropdown()) {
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

    public function menulist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->SuperAdminModel->fetchdropdownlist('menus')) {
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
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function uploadFile()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params = $this->input->post();
            $file_path = $params['filepath'];
            if ($_FILES['file']['name'] != '') {
                if (!is_dir($file_path)) {
                    mkdir($file_path, 0777);
                }
                $time = time();
                $config['upload_path'] = $file_path;
                $config['file_name'] = $time . $_FILES['file']['name'];
                $uploadfile = $config['file_name'];
                $config['allowed_types'] = 'gif|jpg|png|bmp|jpeg|pdf';
                $config['image_library'] = 'gd2';
                $config['overwrite'] = true;
                $config['encrypt_name'] = false;
                $config['remove_spaces'] = false;

                $this->load->library('upload', $config);

                if (!is_dir($config['upload_path'])){
                    die("THE UPLOAD DIRECTORY DOES NOT EXIST");
                }
                if (!$this->upload->do_upload('file')) {
                    echo "error";
                    die;
                } else {
                    $this->upload->initialize($config);
                    $source_image = realpath($file_path . $uploadfile);
                    $config['image_library']   = 'gd2';
                    $config['source_image']    = $source_image;
                    $config['create_thumb']    = true;
                    $config['maintain_ratio']  = false;
                    $config['new_image']       =    $file_path . $time . $_FILES['file']['name'];
                    $config['thumb_marker']    = '';
                }
                $arr = array(
                    'Status' => "Success",
                    'data' => $uploadfile,
                    "msg" => "profile photo"
                );
            } else {
                $arr = array('Status' => "Success", 'data' => [], "msg" => "something is wrong");
            }
            echo json_encode($arr);
        }
    }

    public function adminDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $id = $jwtData['ID'];
                if ($data = $this->SuperAdminModel->getadminDropdown($id)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data,);
                } else {
                    http_response_code('400');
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

    public function getAdminReporttable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $superAdminID = $jwtData['ID'];
                if ($jwtData['role'] == 'superadmin') {
                    $totalRows = $this->CommonModel->fetch_all_table_RowCount("admin", array("created_by" => $superAdminID));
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
                            if ($data = $this->SuperAdminModel->getadminData($superAdminID, $offset, $perPage)) {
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
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "failed", 'msg' => TRY_TO_UNAUTHORIZED_ACCESS);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getAdminbranchData()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);

                if ($jwtData['role'] == 'superadmin') {
                    $adminID = $this->input->get('admin_id');
                } elseif ($jwtData['role'] == 'admin') {
                    $adminID = $jwtData['ID'];
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => TRY_TO_UNAUTHORIZED_ACCESS);
                    echo json_encode($arr);
                    exit;
                }
                if ($data = $this->SuperAdminModel->getbranchData($adminID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data);
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function getSchoolDetailsByAdminId()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('id');
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->CommonModel->getdatabyID('admin', array("id" => $id))) {
                    if ($schools = $this->CommonModel->getdatabyID('branch', array("fk_admin_id" => $id))) {
                        foreach ($schools  as $key => $dt) {
                            $active_sessionData = $this->BranchModel->active_session($dt['branch_id']);
                            $active_session = $active_sessionData[0]['session_id'];
                            $schools[$key]['payments']    = $this->getbranchUpccomingPayment($dt['branch_id'], $active_session);
                        }
                    }
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $schools,
                        'admin' => $data
                    );
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    // For Branch Online Payment 
    public function getUpccomingPaymentForBranch()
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
                $active_session = $jwtData['active_session'];
                $payment = $this->getbranchUpccomingPayment($branchID, $active_session);
                echo json_encode($payment);
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }
    private function getbranchUpccomingPayment($branch_id, $active_session)
    {

        $student_count = $this->SuperAdminModel->getStudentCountBySchool($branch_id, $active_session);
        $schools = $this->CommonModel->getdatabyID('branch', array("branch_id" => $branch_id));
        $per_student_cost = $schools[0]['per_student_cost'];
        if ($per_student_cost != null || $per_student_cost != 0) {
            $academic_year = $this->CommonModel->getdatabyID('academy_years', array("fk_branchID" => $branch_id, 'status' => 'Active'));
            $end_date = new DateTime($academic_year[0]['end_date'] . ' +1 day');
            $start_date = new DateTime($schools[0]['start_date']);
            $interval = new DateInterval('P1M');
            $paying_period = new DatePeriod($start_date, $interval, $end_date);
            $paying_months = [];
            foreach ($paying_period as $payu) {
                $paying_months[] = $payu->format('Y-m-d');
            }
            if ($paid_payments = $this->SuperAdminModel->existingPayments($branch_id)) {
                $monthly_schedule_payment_date = array_column($paid_payments, 'monthly_schedule_payment_date');
                $paying_months = array_values(array_diff($paying_months, $monthly_schedule_payment_date));
            } else {
                $paid_payments = [];
            }
            $pending_array = [];
            foreach ($paying_months as $payu) {
                $total_payment = $student_count * $per_student_cost;
                $payment_arr_enc = array(
                    'payment_month' => $payu,
                    'amount' => $total_payment,
                );
                //$this->objOfJwt->GenerateToken()
                $payment_array = array(
                    'payment_month' => $payu,
                    'status' => 'pending',
                    'amount' => $total_payment,
                    'no_student' => $student_count,
                    'fk_branchID' => $branch_id,
                    'enc_data' => $this->objOfJwt->GenerateToken($payment_arr_enc),
                );
                array_push($pending_array, $payment_array);
            }
            return array(
                'paid' => $paid_payments,
                'pending' => $pending_array,
            );
        } else {
            return array(
                'paid' => [],
                'pending' => []
            );
        }
    }

    public function updateBranchDetails()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $params = $this->input->post();
                if (empty($params['start_date']) || empty($params['per_student_cost'])) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    $userDetails = array(
                        'start_date' =>   $this->input->post('start_date'),
                        'per_student_cost' => $this->input->post('per_student_cost'),
                        'admin_commission' => $this->input->post('admin_commission'),
                    );
                    if ($this->CommonModel->data_update('branch', $userDetails, array('branch_id' => $params['id']))) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => [$params],
                            "msg" => "Branch Updated Successfully"
                        );
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Something Went Wrong, please try again later");
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function getBranchDataById()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                $branch_id = $this->input->get('branch_id');
                if ($data = $this->CommonModel->getdatabyID('branch', array("branch_id" => $branch_id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data,);
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }
    public function payingMonthlyPayment()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $p = json_decode(file_get_contents('php://input'), true);
                $params = $p['arg'];
                if (empty($params['admin_id']) || empty($params['amount'])) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    $data = json_decode($params['data'], true);
                    $adminData = $this->AdminInvoiceModel->fetchAdminTable($params['admin_id']);
                    $params['client_transaction_id'] = time();
                    $discount_amount = !empty($params['amount']) ? (int) $params['amount'] : '';
                    if (collect_payment($adminData, $params['admin_id'], $data[0]['fk_branchID'], $params, $discount_amount, $data)) {
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            'msg' => "Payment successfully Done!"
                        );
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => "Receipt add failed"
                        );
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }


    /* ------------- send invoice -------------- */
    public function send_invoice($invoice_data)
    {
        try {

            $monthly_pays = '';
            $i = 1;
            foreach ($invoice_data['monthly_payments'] as $payment) {
                $date = new DateTime($payment['payment_month']);
                $payment_date = $date->format('F, Y');
                $monthly_pays .= '
                                <tr>
                                    <td class="center">' . $i . '</td>
                                    <td>' . $payment_date . '</td>
                                    <td class="center">997331</td>
                                    <td class="center">1 Month</td>
                                    <td class="right">&#8377;' . $payment['amount'] . '</td>
                                    <td class="center">Month</td>
                                    <td class="right">&#8377;' . $payment['amount'] . '</td>
                                </tr>';
                $i++;
            }

            if (isset($invoice_data['total_payment']['igst']) && !empty($invoice_data['total_payment']['igst'])) {
                $gst = '<tr>
                            <td colspan="6" class="total-section">OUT PUT IGST (INTEGRATED TAX)</td>
                            <td class="right">&#8377;' . $invoice_data['total_payment']['igst'] . '</td>
                        </tr>';
            } else {
                $gst = '<tr>
                            <td colspan="6" class="total-section">OUT PUT CGST (CENTRAL TAX)</td>
                            <td class="right">&#8377;' . $invoice_data['total_payment']['cgst'] . '</td>
                        </tr>
                        <tr>
                            <td colspan="6" class="total-section">OUTPUT SGST (STATE TAX)</td>
                            <td class="right">&#8377;' . $invoice_data['total_payment']['sgst'] . '</td>
                        </tr>';
            }

            $round_off = round($invoice_data['total_payment']['grand_total']) - $invoice_data['total_payment']['grand_total'];

            if ($invoice_data['total_payment']['gst_type'] === 'in_state') {
                $tax_amount = $invoice_data['total_payment']['cgst'] + $invoice_data['total_payment']['sgst'];
                $tax_breakdown = '<div class="tax-breakdown">
                        <table class="tax-table">
                            <thead>
                                <tr>
                                    <th rowspan="2">HSN/SAC</th>
                                    <th rowspan="2">Taxable Value</th>
                                    <th colspan="2">CGST</th>
                                    <th colspan="2">SGST/UTGST</th>
                                    <th rowspan="2">Total Tax Amount</th>
                                </tr>
                                <tr>
                                    <th>Rate</th>
                                    <th>Amount</th>
                                    <th>Rate</th>
                                    <th>Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>997331</td>
                                    <td>&#8377;' . $invoice_data['total_payment']['payment_amount'] . '</td>
                                    <td>9%</td>
                                    <td>&#8377;' . $invoice_data['total_payment']['cgst'] . '</td>
                                    <td>9%</td>
                                    <td>&#8377;' . $invoice_data['total_payment']['sgst'] . '</td>
                                    <td style="font-weight: bold;">&#8377;' . $tax_amount . '</td>
                                </tr>
                                
                            </tbody>
                        </table>
                    </div>';
            } else {
                $tax_amount = $invoice_data['total_payment']['igst'];
                $tax_breakdown = '<div class="tax-breakdown">
                    <table class="tax-table">
                            <thead>
                                <tr>
                                    <th rowspan="2">HSN/SAC</th>
                                    <th rowspan="2">Taxable Value</th>
                                    <th colspan="2">IGST</th>
                                    <th rowspan="2">Total Tax Amount</th>
                                </tr>
                                <tr>
                                    <th>Rate</th>
                                    <th>Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>997331</td>
                                    <td>&#8377;' . $invoice_data['total_payment']['payment_amount'] . '</td>
                                    <td>18%</td>
                                    <td>&#8377;' . $invoice_data['total_payment']['igst'] . '</td>
                                    <td style="font-weight: bold;">&#8377;' . $tax_amount . '</td>
                                </tr>
                                
                            </tbody>
                        </table>
                    </div>';
            }

            $numbers_to_words_helper = new Number_to_words_helper();

            $tax_amnt_parts = explode('.', (string)$tax_amount);
            $tax_whole = $tax_amnt_parts[0];
            $tax_fraction = $tax_amnt_parts[1] != 0 ? $tax_amnt_parts[1] : null;

            $tax_amnt_in_words = $numbers_to_words_helper->indianCurrencyWords((int)$tax_whole) . " Rupees" . ($tax_fraction ? " and " . $numbers_to_words_helper->indianCurrencyWords((int)$tax_fraction) . " Paise" : '');

            $html = '<!DOCTYPE html>
            <html lang="en">
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>Invoice - UBK INFOTECH PVT LTD</title>
                <style>
                    body {
                        font-family: "DejaVu Sans", sans-serif;
                        font-size: 8px;
                        line-height: 1.2;
                        margin: 0;
                        padding: 0;
                        box-sizing: border-box;
                    }
                    
                    .invoice-container {
                        /* max-width: 800px; */
                        margin: 0 auto;
                        border: 1px solid #000;
                    }
                    
                    .invoice-header {
                        text-align: center;
                        font-size: 15px;
                        font-weight: bold;
                        padding: 5px;
                        border-bottom: 1px solid #000;
                    }
                    
                    .company-info {
                        /* display: flex; */
                        border-bottom: 1px solid #000;
                    }
                    
                    .company-details {
                        padding: 5px;
                        border-right: 1px solid #000;
                    }
                    
                    .invoice-details {
                        flex: 1;
                        /* padding: 5px; */
                    }
                    
                    .buyer-info {
                        /* display: flex; */
                        /* border-bottom: 1px solid #000; */
                    }
                    
                    .buyer-details {
                        flex: 2;
                        padding: 5px;
                        width: 51.625%;
                        border-right: 1px solid #000;
                    }
                    
                    .terms-condition {
                        flex: 1.671;
                        padding: 5px;
                        text-align: center;
                        font-weight: bold;
                        vertical-align: top;
                    }
                    
                    .items-table {
                        width: 100%;
                        border-collapse: collapse;
                        border-left: none;
                        border-right: none;
                    }
                    
                    .items-table th,
                    .items-table td {
                        border: 1px solid #000;
                        padding: 8px;
                        text-align: left;
                    }
                    
                    .items-table th:first-child,
                    .items-table td:first-child {
                        border-left: none;
                    }
                    
                    .items-table th:last-child,
                    .items-table td:last-child {
                        border-right: none;
                    }
                    
                    .items-table th {
                        background-color: #f0f0f0;
                        font-weight: bold;
                        text-align: center;
                    }
                    
                    .items-table .center {
                        text-align: center;
                    }
                    
                    .items-table .right {
                        text-align: right;
                    }
                    
                    .total-section {
                        text-align: right;
                        padding-right: 8px;
                    }
                    
                    .amount-words {
                        padding: 5px;
                        margin-top: 0;
                    }
                    
                    .tax-breakdown {
                        margin-top: 10px;
                    }
                    
                    .tax-table {
                        width: 100%;
                        border-collapse: collapse;
                        margin-top: 10px;
                        border-left: none;
                        border-right: none;
                    }
                    
                    .tax-table th,
                    .tax-table td {
                        border: 1px solid #000;
                        padding: 5px;
                        text-align: center;
                    }
                    
                    .tax-table th:first-child,
                    .tax-table td:first-child {
                        border-left: none;
                    }
                    
                    .tax-table th:last-child,
                    .tax-table td:last-child {
                        border-right: none;
                    }
                    
                    .tax-table th {
                        background-color: #f0f0f0;
                    }
                    
                    .tax-words {
                        margin-top: 10px;
                        padding: 5px;
                    }
                    
                    .footer-section {
                        margin-top: 15px;
                    } 
                    
                    .bank-details {
                        flex: 1;
                        padding: 5px;
                    }
                    
                    .company-signature {
                        flex: 1;
                        padding: 5px;
                        text-align: right;
                    }
                    
                    .declaration {
                        padding: 5px;
                        border-top: 1px solid #000;
                        border-bottom: 1px solid #000;
                    }
                    
                    .jurisdiction {
                        text-align: center;
                        margin-top: 10px;
                        font-weight: bold;
                    }
                    
                    .computer-generated {
                        text-align: center;
                        margin-top: 5px;
                        font-size: 10px;
                    }
                </style>
            </head>
            <body>
                <div class="invoice-container">
                    <!-- Invoice Header -->
                    <div class="invoice-header">
                        INVOICE
                    </div>

                    <!-- Company Info and Invoice Details -->
                    <!-- <div class="company-info"> -->
                        <table style="width: 100%; font-size: 10px; border-collapse: collapse;line-height:15px">
                        <!-- <div class="company-details" style="display: inline-block;width: 50%;"> -->
                            <tr>
                                <td style="border-bottom: 1px solid #000; border-right: 1px solid #000; border-collapse: collapse; padding: 5px;width: 50%;">
                            <strong>UBK INFOTECH PVT LTD</strong><br>
                            191,Debinibas Road, 2nd Floor,Near Bogola Mandir,Metijheel Kolkata-700074<br>
                            PH: 6200938310/8617758895<br>
                            E-Mail: info@ubkinfotech.com<br>
                            GSTIN/UIN: 19AACCU7698D1ZT<br>
                            State Name: West Bengal, Code: 19<br>
                            CIN: U72900WB2021PTC242955
                        </td>
                        <!-- <div class="invoice-details" style="display: inline-block;"> -->
                            <td style="border-bottom: 1px solid #000;border-collapse: collapse;padding: 5px;">
                            <table style="width: 100%; font-size: 10px;">
                                <tr>
                                    <td><strong>Invoice No.</strong></td>
                                    <td><strong>Dated</strong></td>
                                </tr>
                                <tr>
                                    <td>' . $invoice_data["total_payment"]["receipt_no"] . '</td>
                                    <td>' . $invoice_data["total_payment"]["receipt_date"] . '</td>
                                </tr>
                                <tr>
                                    <td><strong>Note</strong></td>
                                    <td><strong>Mode/Terms of Payment</strong></td>
                                </tr>
                                <tr>
                                    <td>' . $invoice_data["total_payment"]["notes"] . '</td>
                                    <td>' . $invoice_data["total_payment"]["payment_mode"] . '</td>
                                </tr>
                                <tr>
                                    <td><strong>Reference No. & Date</strong></td>
                                    <td><strong>Dated</strong></td>
                                </tr>
                                <tr>
                                    <td></td>
                                    <td></td>
                                </tr>
                            </table>
                            </td>
                        </tr>
                    </table>

                    <!-- Buyer Info and Terms -->
                    <!-- <div class="buyer-info"> -->
                        <table style="width: 100%; font-size: 10px; border-collapse: collapse;line-height:15px">
                        <!-- <div class="buyer-details" style="display: inline-block;width: 50%;"> -->
                            <tr>
                            <td style="border-bottom: 1px solid #000;border-right: 1px solid #000; border-collapse: collapse;padding: 5px;width: 50%;">
                            <strong>Buyer (Bill to)</strong><br>
                            Name: ' . $invoice_data["admin"]["name"] . '<br>
                            PH: ' . $invoice_data["admin"]["phone"] . '<br>
                            Email: ' . $invoice_data["admin"]["email_id"] . '<br>
                            GSTIN/UIN: ' . $invoice_data["admin"]["gstin"] . '<br>
                            City Name: ' . $invoice_data["admin"]["location"] . '
                            </td>
                        <!-- <div class="terms-condition" style="display: inline-block;"> -->
                            <td style="border-bottom: 1px solid #000; border-collapse: collapse;padding: 5px; text-align: start; vertical-align: top;font-weight: bold;">Terms & Condition</td>
                            </tr>
                    </table>
                    
                    <!-- Items Table -->
                    <table class="items-table">
                        <thead>
                            <tr>
                                <th>SI No.</th>
                                <th>Description</th>
                                <th>HSN/SAC</th>
                                <th>Month</th>
                                <th>Rate</th>
                                <th>per</th>
                                <th>Amount (Incl. of Tax)</th>
                            </tr>
                        </thead>
                        <tbody>
                            ' . $monthly_pays . '
                            <tr>
                                <td colspan="6" class="total-section"><strong>TOTAL</strong></td>
                                <td class="right"><strong>&#8377;' . $invoice_data['total_payment']['main_amount'] . '</strong></td>
                            </tr>
                            <tr>
                                <td colspan="6" class="total-section">DISCOUNT</td>
                                <td class="right">-' . $invoice_data['total_payment']['discount'] . '&#8377;</td>
                            </tr>
                            "' . $gst . '"
                            <tr>
                                <td colspan="6" class="total-section">ROUND OFF</td>
                                <td class="right">' . round($round_off, 2) . '&#8377;</td>
                            </tr>
                            <tr>
                                <td colspan="6" class="total-section"><strong>GRAND TOTAL</strong></td>
                                <td class="right"><strong>&#8377;' . round($invoice_data['total_payment']['grand_total']) . '</strong></td>
                            </tr>
                        </tbody>
                    </table>
                    
                    <!-- Amount in Words -->
                    <div class="amount-words">
                        Total Amount (in words):<strong> ' . ucwords($numbers_to_words_helper->indianCurrencyWords(round($invoice_data['total_payment']['grand_total']))) . ' Rupees Only </strong>
                    </div>
                    
                    <!-- Tax Breakdown -->
                    ' . $tax_breakdown . '
                    
                    <!-- Tax Amount in Words -->
                    <div class="tax-words">
                        TAX Amount (in words):<strong> ' . ucwords($tax_amnt_in_words) . ' Only </strong> 
                    </div>
                    
                    <!-- Footer Section -->
                    <!-- <div class="footer-section"> -->
                        <table style="width: 100%; font-size: 10px; border-collapse: collapse;line-height:15px">
                        <!-- <div class="bank-details" style="display: inline-block;width: 80%;"> -->
                            <tr>
                                <td style="width: 50%;padding: 5px;">
                            <strong>Company&apos;s bank Details</strong><br>
                            Bank Name &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: STATE BANK OF INDIA<br>
                            A/C No &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;:
                            39856263832<br>
                            Branch &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;:
                            CALCUTTA AIRPORT<br>
                            IFSC Code &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: SBIN0003029<br>
                            <strong>Company&apos;s PAN &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: AACCU7698D</strong>
                        </td>
                        <td style="text-align: right;padding: 5px;">
                            <strong>UBK INFOTECH PVT LTD</strong><br><br><br><br>
                            <strong>Authority Signature</strong>
                        </td>
                    </tr>
                    </table>
                    
                    <!-- Declaration -->
                    <div class="declaration">
                        <strong>Declaration</strong><br>
                        We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.
                    </div>
                    
                    <!-- Jurisdiction -->
                    <div class="jurisdiction">
                        SUBJECT TO KOLKATA JURISDICTION
                    </div>
                    
                    <!-- Computer Generated -->
                    <div class="computer-generated">
                        This is a Computer Generated Invoice
                    </div>
                </div>
            </body>
            </html>';

            $generate_pdf_helper = new Generate_pdf_helper();
            $email_helper = new Email_helper();
            $save_path = "uploads/invoice/";
            $file_name = str_replace('/', '', $invoice_data["total_payment"]["receipt_no"]) . ".pdf";
            $file = $generate_pdf_helper->html_to_pdf($html, $save_path, $file_name);

            $email_body = '<!DOCTYPE html>
                           <html>
                                   <body style="font-family: Arial, sans-serif; color: #333; line-height: 1.6;">
                                    <p>Dear Ravi Kumar,</p>

                                    <p>
                                        Please find attached the invoice <strong>' . $invoice_data['total_payment']['receipt_no'] . '</strong> dated 
                                        <strong>' . $invoice_data["total_payment"]["receipt_date"] . '</strong> for the total amount of <strong>&#8377;' . round($invoice_data['total_payment']['grand_total']) . '</strong>.
                                    </p>

                                    <p>
                                        Let us know if you have any questions.<br>
                                        Thank you for your continued support.
                                    </p>

                                    <br>

                                    <p>
                                        Best regards,<br>
                                        <strong>UBK INFOTECH PVT LTD</strong><br>
                                        &#128222; 6200938310 / 8617756695<br>
                                        ✉️ <a href="mailto:info@ubkinfotech.com">info@ubkinfotech.com</a>
                                    </p>
                                </body>
                                </html>
                                ';

            $email_data = [
                'from_email' => 'noreply@ubkerp.com',
                'from_name' => 'UBK INFOTECH PVT LTD',
                'to_email' => $invoice_data['admin']['email_id'],
                'to_name' => $invoice_data['admin']['name'],
                'subject' => 'Invoice ' . $invoice_data['total_payment']['receipt_no'] . ' - ₹' . round($invoice_data['total_payment']['grand_total']),
                'html_body' => $email_body,
                'attachment_path' => $file['file_path'],
                'attachment_name' => $file['file_name']
            ];
            $data = $email_helper->send_email_with_attachment($email_data);
            if ($data['success']) {
                return array('Status' => true, "message" => $data['message'], "data" => $data['data']);
            } else {
                return array('Status' => false, "message" => $data['message']);
            }
        } catch (Exception $e) {
            return array("Status" => false, "message" => $e->getMessage());
        }
    }

    //---- Branch Notifications-///
    public function addBranchNotification()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $params = $this->input->post();
                if (empty($params['title']) || empty($params['description']) || empty($params['notify_to'])) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($params['notify_to'] == 'specific') {
                        $branches = $params['fk_branchID'];
                        foreach ($branches as $b) {
                            $userDetails = array(
                                'fk_branchID' => $b,
                                'title' => $params['title'],
                                'description' =>  $params['description'],
                                'status' => 'active',
                                'notify_to' => $params['notify_to'],
                            );
                            $adminID[] = $this->SuperAdminModel->common_insert('branch_notification', $userDetails);
                        }
                        if (count($adminID) == count($branches)) {
                            $userDetails['id'] = $adminID;
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $userDetails,
                                "msg" => "Branch Notifications Added Successfully"
                            );
                        } else {
                            http_response_code('400');
                            $arr = array(
                                'Status' => "Failed",
                                'data' => [],
                                "msg" => PLEASE_TRY_AGAIN
                            );
                        }
                    } else if ($params['notify_to'] == 'all') {
                        $userDetails = array(
                            'title' => $params['title'],
                            'description' =>  $params['description'],
                            'status' => 'active',
                            'notify_to' => $params['notify_to'],
                        );
                        if ($adminID = $this->SuperAdminModel->common_insert('branch_notification', $userDetails)) {
                            $userDetails['id'] = $adminID;
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $userDetails,
                                "msg" => "Branch Notifications Added Successfully"
                            );
                        } else {
                            http_response_code('400');
                            $arr = array(
                                'Status' => "Failed",
                                'data' => [],
                                "msg" => "Something went wrong! Try Again Later"
                            );
                        }
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }
    public function editBranchNotification()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $params = $this->input->post();
                if (empty($params['title']) || empty($params['description']) || empty($params['notify_to'])) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                     $this->objOfJwt->DecodeToken($header['Authorization']);
                    $userDetails = array(
                        'fk_branchID' => (isset($params['fk_branchID']) && !empty($params['fk_branchID'])) ? $params['fk_branchID'] : null,
                        'title' => $params['title'],
                        'description' =>  $params['description'],
                        'notify_to' => $params['notify_to'],
                    );

                    if ($adminID = $this->CommonModel->data_update('branch_notification', $userDetails, array('id' => $params['id']))) {
                        $userDetails['id'] = $adminID;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $userDetails,
                            "msg" => "Branch Notifications Edited Successfully"
                        );
                    } else {
                        http_response_code('400');
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => "Something went wrong! Try Again Later"
                        );
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }
    public function deleteBranchNotifications(int $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->CommonModel->data_remove('branch_notification', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => DELETE_SUCCESSFULL);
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

    public function getBranchNotificationTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'superadmin') {
                    $totalRows = $this->SuperAdminModel->getTotalRows("branch_notification");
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
                            if ($data = $this->SuperAdminModel->fetchalltable('branch_notification', $offset, $perPage)) {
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
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "failed", 'msg' => TRY_TO_UNAUTHORIZED_ACCESS);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getBranchNotificationDataById()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);

                if ($jwtData['role'] == 'superadmin') {
                    $id = $this->input->get('id');
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => TRY_TO_UNAUTHORIZED_ACCESS);
                    echo json_encode($arr);
                    exit;
                }
                if ($data = $this->CommonModel->getdatabyID('branch_notification', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, 'msg' => 'Here is your data');
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", 'data' => [], 'msg' => 'No data found');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function changeNotificationStatus()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $params = $this->input->post();
                if (empty($params['title']) || empty($params['description']) || empty($params['notify_to'])) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    $userDetails = array(
                        'status' => $params['status']
                    );
                    if ($adminID = $this->CommonModel->data_update('branch_notification', $userDetails, array('id' => $params['id']))) {
                        $userDetails['id'] = $adminID;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $userDetails,
                            "msg" => "Branch Notifications Edited Successfully"
                        );
                    } else {
                        http_response_code('400');
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => "Something went wrong! Try Again Later"
                        );
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }
    public function addAdminExpenseHead()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $params = $this->input->post();
                if (empty($params['expensehead'])) {
                    $arr = array('Status' => "Failed", "msg" => PLEASE_TRY_AGAIN);
                } else {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    $userDetails = array(
                        'exp_category' => $params['expensehead'],
                        'description' => $params['description'],
                    );

                    if ($adminID =  $this->SuperAdminModel->common_insert('admin_expense_head', $userDetails)) {
                        $userDetails['id'] = $adminID;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $userDetails,
                            "msg" => "Expense Head Added Successfully"
                        );
                    } else {
                        http_response_code('400');
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => "Something went wrong! Try Again Later"
                        );
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function editAdminExpenseHead()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $params = $this->input->post();
                if (empty($params['expensehead'])) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    $adminID = $params['id'];
                    $userDetails = array(
                        'exp_category' => $params['expensehead'],
                        'description' => $params['description'],
                    );
                    if ($data = $this->CommonModel->data_update('admin_expense_head', $userDetails, array('id' => $params['id']))) {
                        $params['id'] = $adminID;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => [$params],
                            "msg" => "Admin Expense Head Edited Successfully"
                        );
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Update Failed");
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function deleteAdminExpenseHead($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                
              //$oldData = $this->CommonModel->getdatabyID('admin_expense_head', array("id" => $id));


                if ($data = $this->CommonModel->data_remove('admin_expense_head', array("id" => $id))) {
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

    public function getAdminExpenseHeadById()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);

                if ($jwtData['role'] == 'superadmin') {
                    $superAdminID = $jwtData['ID'];
                    $branch_id = $this->input->get('branch_id');
                } elseif ($jwtData['role'] == 'admin') {
                    $adminID = $jwtData['ID'];
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => 'Try To unauthorized Access');
                    echo json_encode($arr);
                    exit;
                }
                if ($data = $this->CommonModel->getdatabyID('admin_expense_head', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, 'msg' => 'Here is your data');
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", 'data' => [], 'msg' => 'No data found');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function getAdminExpenseTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'superadmin') {
                    $totalRows = $this->SuperAdminModel->getTotalRows("admin_expense_head");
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
                            if ($data = $this->SuperAdminModel->fetchalltable('admin_expense_head', $offset, $perPage)) {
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
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "failed", 'msg' => 'Try To unauthorized Access');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getAdminExpenseDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'superadmin') {
                    if ($data = $this->SuperAdminModel->getDropDownCommon('admin_expense_head', 'exp_category')) {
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
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "failed", 'msg' => 'Trying To Unauthorized Access');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getAdminSchoolDropdown()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'superadmin') {
                    if ($admins = $this->CommonModel->getimagebyID('CONCAT("p_", id) as value, CONCAT("p_", id) as `key` ,name as title, id', 'admin', array('id !=' => 0))) {
                        // print_r($admins);
                        // exit;
                        foreach ($admins as &$dt) {
                            $schools = $this->CommonModel->getimagebyID('branch_id as value, branch_name as title, branch_id as key', 'branch', array('fk_admin_id' => $dt['id']));
                            $dt['children'] = $schools;
                        }
                        $arr = array(
                            'Status' => "Success",
                            'data' => $admins,
                        );
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => NO_DATA_FOUND
                        );
                    }
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "failed", 'msg' => 'Trying To Unauthorized Access');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function addExpense()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $params = $this->input->post();
                if (empty($params['amount']) || empty($params['date']) || empty($params['expense_head']) || empty($params['payment_mode']) || empty($params['admin_id'])) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $id = $jwtData['ID'];

                    $userDetails = array(
                        'exp_head_id' => $params['expense_head'],
                        'name' => $params['name'],
                        'invoice_no' => '',
                        'date' => $params['date'],
                        'amount' => $params['amount'],
                        'documents' => $params['doc'],
                        'note' => $params['note'],
                        'payment_mode' => $params['payment_mode'],
                    );

                    if ($expense_id =  $this->SuperAdminModel->common_insert('admin_expenses', $userDetails)) {
                        $userDetails['id'] = $expense_id;
                        $invoice_no = "UBK/EXP/" . $expense_id . "/2024";
                        $invoice_update = $this->CommonModel->data_update('admin_expenses', array('invoice_no' => $invoice_no), array('id' => $expense_id));

                        $client_id_array = explode(',', $params['admin_id']);

                        if (is_array($client_id_array) && !empty($client_id_array)) {

                            foreach ($client_id_array as $cid) {
                                if (strpos($cid, 'p_') !== false) {
                                    $agent_id = str_replace('p_', '', $cid);
                                    $schools = $this->CommonModel->getimagebyID('branch_id', 'branch', array('fk_admin_id' => $agent_id));
                                    if ($schools) {
                                        foreach ($schools as $dt) {
                                            $in_array = array(
                                                'fk_admin_expense_id' => $expense_id,
                                                'fk_client_id' => $dt['branch_id']
                                            );
                                            // print_r($in_array);exit;
                                            $this->SuperAdminModel->common_insert('admin_expenses_invoice', $in_array);
                                        }
                                    }
                                } else {
                                    $in_array = array(
                                        'fk_admin_expense_id' => $expense_id,
                                        'fk_client_id' => $cid
                                    );
                                    $this->SuperAdminModel->common_insert('admin_expenses_invoice', $in_array);
                                }
                            }
                        } else {
                            http_response_code('400');
                            $arr = array(
                                'Status' => "Failed",
                                'data' => [],
                                "msg" => "Something went wrong!"
                            );
                        }

                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $userDetails,
                            "msg" => "Expense Recorded Successfully"
                        );
                    } else {
                        http_response_code('400');
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => "Something went wrong! Try Again Later"
                        );
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function getExpenseTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $superAdminID = $jwtData['ID'];
                if ($jwtData['role'] == 'superadmin') {
                    $totalRows = $this->SuperAdminModel->getTotalRows("admin_expenses");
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
                            if ($data = $this->SuperAdminModel->fetchalltable('admin_expenses', $offset, $perPage)) {
                                foreach ($data as &$dt) {
                                    $clients = $this->CommonModel->getimagebyID('fk_client_id', 'admin_expenses_invoice', array('fk_admin_expense_id' => $dt['id']));
                                    $dt['clients'] = array_column($clients, 'fk_client_id');
                                    $expense_head = $this->CommonModel->getimagebyID('exp_category, description', 'admin_expense_head', array('id' => $dt['exp_head_id']));
                                    $dt['expense_head'] = $expense_head;
                                }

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
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "failed", 'msg' => 'Try To unauthorized Access');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    //---- Income ----///

    public function addAdminIncomeHead()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $params = $this->input->post();
                if (empty($params['incomehead'])) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $id = $jwtData['ID'];

                    $userDetails = array(
                        'income_category' => $params['incomehead'],
                        'description' => $params['description'],
                    );

                    if ($adminID =  $this->SuperAdminModel->common_insert('admin_income_head', $userDetails)) {
                        $userDetails['id'] = $adminID;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $userDetails,
                            "msg" => "Income Head Added Successfully"
                        );
                    } else {
                        http_response_code('400');
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => "Something went wrong! Try Again Later"
                        );
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function getAdminIncomeTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $superAdminID = $jwtData['ID'];
                if ($jwtData['role'] == 'superadmin') {
                    $totalRows = $this->SuperAdminModel->getTotalRows("admin_income_head");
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
                            if ($data = $this->SuperAdminModel->fetchalltable('admin_income_head', $offset, $perPage)) {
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
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "failed", 'msg' => 'Try To unauthorized Access');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function editAdminIncomeHead()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $params = $this->input->post();
                if (empty($params['incomehead'])) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $id = $jwtData['ID'];
                    $adminID = $params['id'];
                    //$newpassword = password_hash($params['password'], PASSWORD_DEFAULT);
                    $userDetails = array(
                        'income_category' => $params['incomehead'],
                        'description' => $params['description'],
                    );
                    if ($data = $this->CommonModel->data_update('admin_income_head', $userDetails, array('id' => $params['id']))) {
                        $params['id'] = $adminID;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => [$params],
                            "msg" => "Admin Income Head Edited Successfully"
                        );
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Update Failed");
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function getAdminIncomeHeadById()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);

                if ($jwtData['role'] == 'superadmin') {
                    $superAdminID = $jwtData['ID'];
                    $branch_id = $this->input->get('branch_id');
                } elseif ($jwtData['role'] == 'admin') {
                    $adminID = $jwtData['ID'];
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => 'Try To unauthorized Access');
                    echo json_encode($arr);
                    exit;
                }
                if ($data = $this->CommonModel->getdatabyID('admin_income_head', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, 'msg' => 'Here is your data');
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", 'data' => [], 'msg' => 'No data found');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function deleteAdminIncomeHead($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->CommonModel->data_remove('admin_income_head', array("id" => $id))) {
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

    public function getAdminIncomeDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'superadmin') {
                    if ($data = $this->SuperAdminModel->getDropDownCommon('admin_income_head', 'exp_category')) {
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
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "failed", 'msg' => 'Trying To Unauthorized Access');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    //---- Agent Commissions-///

    public function getAgentPaymentsPerSchool()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->SuperAdminModel->getAgentPaymentsPerSchool($id)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, 'msg' => 'Here is your data');
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", 'data' => [], 'msg' => 'No data found');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }




    // private function calculateTotalCommission($fk_agent_id,$fk_branchID,$receipt_date,$agent_commission,$fk_paying_monthly_payments)
    // {
    //     $formatted_date = $receipt_date->format('m/y');
    //         $rand = rand(1000, 9999);

    //         $receipt_no = "UBK/PAY/" . $rand . "/" . $formatted_date;

    //             $insert_array = array(
    //                 'fk_agent_id' => $fk_agent_id,
    //                 'fk_branchID' =>  $fk_branchID,
    //                 'receipt_date' => $receipt_date,
    //                 'receipt_no' => $receipt_no,
    //                 'agent_commission' => $agent_commission,
    //                 'fk_paying_monthly_payments'=>$fk_paying_monthly_payments,
    //                 'status'=>'Pending'
    //             );
    // }



    public function getInvoiceAgentCommission()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'superadmin') {
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "failed", 'msg' => 'Trying To Unauthorized Access');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }



    //---- help page ---///

    public function addInfoCategory()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $params = $this->input->post();
                if (empty($params['cat_heading'])) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $id = $jwtData['ID'];

                    $userDetails = array(
                        'cat_heading' => $params['cat_heading'],
                    );

                    if ($adminID =  $this->SuperAdminModel->common_insert('info_category', $userDetails)) {
                        $userDetails['id'] = $adminID;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $userDetails,
                            "msg" => "Info Category Added Successfully"
                        );
                    } else {
                        http_response_code('400');
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => "Something went wrong! Try Again Later"
                        );
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function editInfoCategory()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $params = $this->input->post();
                if (empty($params['cat_heading'])) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $id = $jwtData['ID'];
                    $adminID = $params['id'];
                    //$newpassword = password_hash($params['password'], PASSWORD_DEFAULT);
                    $userDetails = array(
                        'cat_heading' => $params['cat_heading'],
                    );
                    if ($data = $this->CommonModel->data_update('info_category', $userDetails, array('id' => $params['id']))) {
                        $params['id'] = $adminID;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => [$params],
                            "msg" => "Info Category Edited Successfully"
                        );
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Update Failed");
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function getInfoCategoryDropDown()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'superadmin') {
                    if ($data = $this->SuperAdminModel->getDropDownCommon('info_category', 'cat_heading')) {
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
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "failed", 'msg' => 'Trying To Unauthorized Access');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getInfoCatTable()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $superAdminID = $jwtData['ID'];
                if ($jwtData['role'] == 'superadmin') {
                    $totalRows = $this->SuperAdminModel->getTotalRows("info_category");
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
                            if ($data = $this->SuperAdminModel->fetchalltable('info_category', $offset, $perPage)) {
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
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "failed", 'msg' => 'Try To unauthorized Access');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getInfoCatDataById()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);

                if ($jwtData['role'] == 'superadmin') {
                    $superAdminID = $jwtData['ID'];
                    $branch_id = $this->input->get('branch_id');
                } elseif ($jwtData['role'] == 'admin') {
                    $adminID = $jwtData['ID'];
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => 'Try To unauthorized Access');
                    echo json_encode($arr);
                    exit;
                }
                if ($data = $this->CommonModel->getdatabyID('info_category', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, 'msg' => 'Here is your data');
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", 'data' => [], 'msg' => 'No data found');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function deleteInfoCategory($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->CommonModel->data_remove('info_category', array("id" => $id))) {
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

    public function addInfoSubCategory()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $params = $this->input->post();
                if (empty($params['info_cat_id']) || empty($params['subcat_name'])) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $id = $jwtData['ID'];

                    $userDetails = array(
                        'info_cat_id' => $params['info_cat_id'],
                        'subcat_name' => $params['subcat_name'],
                        'description' => $params['description'],
                        'video_link' => $params['video_link'],
                    );

                    if ($adminID =  $this->SuperAdminModel->common_insert('info_sub_category', $userDetails)) {
                        $userDetails['id'] = $adminID;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $userDetails,
                            "msg" => "Info Sub-Category Added Successfully"
                        );
                    } else {
                        http_response_code('400');
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => "Something went wrong! Try Again Later"
                        );
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function editInfoSubCategory()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $params = $this->input->post();
                if (empty($params['info_cat_id']) || empty($params['subcat_name'])) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $id = $jwtData['ID'];
                    $adminID = $params['id'];
                    //$newpassword = password_hash($params['password'], PASSWORD_DEFAULT);
                    $userDetails = array(
                        'info_cat_id' => $params['info_cat_id'],
                        'subcat_name' => $params['subcat_name'],
                        'description' => $params['description'],
                        'video_link' => $params['video_link'],
                    );
                    if ($data = $this->CommonModel->data_update('info_sub_category', $userDetails, array('id' => $params['id']))) {
                        $params['id'] = $adminID;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => [$params],
                            "msg" => "Info Sub-Category Edited Successfully"
                        );
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Update Failed");
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function getSubCatDataById()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);

                if ($jwtData['role'] == 'superadmin') {
                    $superAdminID = $jwtData['ID'];
                    $branch_id = $this->input->get('branch_id');
                } elseif ($jwtData['role'] == 'admin') {
                    $adminID = $jwtData['ID'];
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => 'Try To unauthorized Access');
                    echo json_encode($arr);
                    exit;
                }
                if ($data = $this->CommonModel->getdatabyID('info_sub_category', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, 'msg' => 'Here is your data');
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", 'data' => [], 'msg' => 'No data found');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function InfoSubCategoryTable()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $superAdminID = $jwtData['ID'];
                if ($jwtData['role'] == 'superadmin') {
                    $totalRows = $this->SuperAdminModel->getTotalRows("info_sub_category");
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
                            if ($data = $this->SuperAdminModel->fetchalltable('info_sub_category', $offset, $perPage)) {
                                foreach ($data as &$dt) {
                                    $category = $this->CommonModel->getdatabyID('info_category', array("id" => $dt['info_cat_id']));
                                    $dt['cat_name'] = $category[0]['cat_heading'];
                                }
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
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "failed", 'msg' => 'Try To unauthorized Access');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    /* --------- super admin dashboard -------------- */
    public function Dashboard()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                // $adminID = $jwtData['ID'];
                if ($jwtData['role'] == 'superadmin') {
                    $total_schools = $this->SuperAdminModel->totalCount('branch') ?? 0;
                    $total_agents = $this->SuperAdminModel->totalCount('admin', ['admin_type' => 'agent']);
                    $total_vendor = $this->SuperAdminModel->totalCount('admin', ['admin_type' => 'vendor']);
                    $total_active_students = $this->SuperAdminModel->totalCount('students', ['is_active' => 'yes']);
                    $income = $this->SuperAdminModel->sumColumn('paying_monthly_payments', 'payment_amount');
                    $total_active_schools = $this->SuperAdminModel->totalCount('branch', ['status' => 'active']);
                    $expenditure = 0;
                    $total_attendence = 0;
                    $pending = 0;
                    $dashboardData = [
                        "total_schools"             => $total_schools,
                        "total_agents"              => $total_agents,
                        "total_vendor"              => $total_vendor,
                        "income"                    => $income,
                        "total_active_schools"       => $total_active_schools,
                        "expenditure"               => $expenditure,
                        "total_attendence"           => $total_attendence,
                        "total_active_students"       => $total_active_students,
                        "pending"                   => $pending,

                    ];
                    // print_r(count($total_schools));exit;
                    http_response_code('200');
                    $arr = array('Status' => "Success", "data" => $dashboardData);
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "Unauthorized", "data" => []);
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function firebaseJsonUpload()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            if ($_FILES['file']['name'] != '') {
                if (!is_dir('uploads/firebase-token/')) {
                    mkdir('uploads/firebase-token/', 0777);
                }
                $time = time();
                $config['upload_path'] = 'uploads/firebase-token/';
                $config['file_name'] = $time . $_FILES['file']['name'];
                $uploadfile = $config['file_name'];
                $config['allowed_types'] = 'json|JSON';
                $config['image_library'] = 'gd2';
                $config['overwrite'] = true;
                $config['encrypt_name'] = false;
                $config['remove_spaces'] = false;

                $this->load->library('upload', $config);

                if (!is_dir($config['upload_path'])) {
                    die("THE UPLOAD DIRECTORY DOES NOT EXIST");
                }
                if (!$this->upload->do_upload('file')) {
                    echo 'error';
                    exit;
                } else {

                    $this->upload->initialize($config);

                    $source_image = realpath('uploads/firebase-token/' . $uploadfile);
                    $config['image_library']   = 'gd2';
                    $config['source_image']    = $source_image;
                    $config['create_thumb']    = true;
                    $config['maintain_ratio']  = false;
                    $config['new_image']       =    'uploads/firebase-token/' . $time . $_FILES['file']['name'];
                    $config['thumb_marker']    = '';
                }
                $arr = array(
                    'Status' => "Success",
                    'data' => $uploadfile,
                    "msg" => "photo added successfully"
                );
            } else {
                $arr = array(
                    'Status' => "Success",
                    'data' => [],
                    "msg" => "something is wrong"
                );
            }
            echo json_encode($arr);
        }
    }
    public function payingAgentCommission()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'superadmin') {

                    $p = json_decode(file_get_contents('php://input'), true);
                    $params = $p['arg'];
                    if ($this->SuperAdminModel->payingAgentCommission($params)) {
                        $arr = array(
                            'Status' => "Success",
                            'data' => [],
                            "msg" => "Payment updated successfully"
                        );
                    } else {
                        $arr = array(
                            'Status' => "Success",
                            'data' => [],
                            "msg" => "something is wrong"
                        );
                    }
                }
            } catch (Exception $e) {

                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
}

