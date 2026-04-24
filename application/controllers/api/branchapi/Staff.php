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

class Staff extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Staff_model');
        $this->load->model('Common_model');
        $this->load->helper('main_helper');
    }

    public function addstaffbasicdetails()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                //$branchID = $jwtData['ID'];
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $params = $this->input->post();
                $email = $params["email"];
                if (empty($params["emp_number"]) || empty($params["role"]) || empty($params["f_name"]) || empty($params["gender"]) || empty($params["dob"]) || empty($email)) {
                    $arr = array('Status' => "Success", 'data' => [], "msg" => REQUIRED_FIELD);
                } else {
                    $check_uniqueEmp = array('employee_id' => $params['emp_number'], 'fk_branchID' => $branchID);
                    if ($data = $this->Common_model->checkIsExist('staff', $check_uniqueEmp)) {
                        echo json_encode(array('status' => 'failed', 'msg' => 'Employee number is Already Exist'));
                        exit;
                    } else {
                        $user_password = get_random_password(10, 10, true);
                        $data_insert = array(
                            'password' => password_hash($user_password, PASSWORD_DEFAULT),
                            'fk_roleid' => $params["role"],
                            'qualification' => $params["education"],
                            'employee_id' => $params["emp_number"],
                            'shift_id' => is_array($params['shift_id']) ? implode(',', $params['shift_id']) : $params['shift_id'],
                            'department' => $params["department"],
                            'designation' => $params["designation"],
                            'name' => $params["f_name"],
                            'contact_no' => $params["contact_no"],
                            'email' => $email,
                            'dob' => date("Y-m-d", strtotime($params["dob"])),
                            'date_of_joining' => date("Y-m-d", strtotime($params["doj"])),
                            'address' => $params["address"],
                            'pan_no' => $this->input->post('pan_no'),
                            'adhar_no' => $this->input->post('adhar_no'),
                            'image' => $params["file"],
                            'surname' => $params["l_name"],
                            'gender' => $params["gender"],
                            'blood_group' => $params["bloodGroup"],
                            'fk_branchID' => $branchID,
                            'is_active' => 1,
                            'steps' => '1'
                        );
                        if ($staffID = $this->Staff_model->add_staff($data_insert, $branchID)) {
                            $data_insert['ID'] = $staffID;
                            $data_insert['Password'] = $user_password;
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => $data_insert, "msg" => "staff added successfully");
                        } else {
                            $arr = array('Status' => "Exist", 'data' => [], "msg" => "Phone Number already exist");
                        }
                    }
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function addstaffExperience()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params = $this->input->post();
            $header = $this->input->request_headers();
            if (!empty($params)) {
                if (empty($params['experience'])) {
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
                        $staffID = $params['staff_id'];
                        foreach ($params['experience'] as $key => $value) {
                            $data = array(
                                'name' => $value['name'],
                                'fk_staffID' => $staffID,
                                'fk_branchID' => $branchID,
                                'from_date' => $value['from'],
                                'to_date' => $value['to'],
                                'image' => $value['image'],
                            );
                            if ($subjectID = $this->Staff_model->addexperiance($data, $staffID)) {
                                http_response_code('200');
                                $arr = array(
                                    'Status' => "Success",
                                    'data' => $subjectID,
                                    "msg" => "Staff experience added Successfully"
                                );
                            } else {
                                $arr = array('Status' => "Failed", 'data' => [], "msg" => "No user found");
                            }
                        }
                    } catch (Exception $e) {
                        http_response_code('401');
                        echo json_encode(array("status" => false, "message" => $e->getMessage()));
                        exit;
                    }
                }
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
            echo json_encode($arr);
        }
    }

    public function addstaffpayroll()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params = $this->input->post();
            $allowances =   $this->input->post('Allowances');
            $dedection = $this->input->post('Dedection');
            $allowancesArr = json_decode($allowances, true);
            $dedectionArr = json_decode($dedection, true);
            $allowance_dedection_array = array_merge($allowancesArr, $dedectionArr);
            $header = $this->input->request_headers();
            $basic_pay = $this->input->post('basic_pay');
            $declarationPERyear = $this->input->post('declarationPERyear');
            $amount = $this->input->post('amount');
            $type = $this->input->post('type');
            $salary_type = $this->input->post('salary_type');
            if (empty($basic_pay) || empty($declarationPERyear) || empty($amount)) {
                $arr = array(
                    'Status' => "Success",
                    'data' => [],
                    "msg" => REQUIRED_FIELD
                );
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
                    $staff_ID =  $this->input->post('staff_id');
                    if ($type == "Permanent") {
                        $data_insert = array(
                            'fk_staffID'     => $staff_ID,
                            'fk_branchID'     => $branchID,
                            'basic_pay'             => $basic_pay,
                            'it_declarationPERyear'     => $declarationPERyear,
                            'net_amount'                 => $amount,
                            'type'    => $type
                        );
                    } elseif ($type == "Nonpermanent") {
                        $data_insert = array(
                            'fk_staffID'     => $staff_ID,
                            'fk_branchID'     => $branchID,
                            'net_amount'     => $basic_pay,
                            'type'            => $type,
                            'salary_type'    => $salary_type
                        );
                    }
                    if ($this->Staff_model->add_payroll($data_insert, $allowance_dedection_array, $branchID, $staff_ID)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$params], "msg" => "Payroll added succesfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Exist", 'data' => [], "msg" => "Please try again later");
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

    public function uploadDocuments()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            if ($_FILES['file']['name'] != '') {

                if (!is_dir('uploads/staff/document/')) {
                    mkdir('uploads/staff/document/', 0777);
                }
                $time = time();
                $config['upload_path'] = 'uploads/staff/document/';
                $config['file_name'] = $time . $_FILES['file']['name'];
                $uploadfile = $config['file_name'];
                $config['allowed_types'] = 'gif|jpg|png|bmp|jpeg|pdf';
                $config['image_library'] = 'gd2';
                $config['overwrite'] = TRUE;
                $config['encrypt_name'] = FALSE;
                $config['remove_spaces'] = FALSE;

                $this->load->library('upload', $config);

                if (!is_dir($config['upload_path'])) die("THE UPLOAD DIRECTORY DOES NOT EXIST");
                if (!$this->upload->do_upload('file')) {
                } else {

                    $this->upload->initialize($config);

                    $source_image = realpath('uploads/staff/document/' . $uploadfile);
                    $config['image_library']   = 'gd2';
                    $config['source_image']    = $source_image;
                    $config['create_thumb']    = TRUE;
                    $config['maintain_ratio']  = FALSE;
                    $config['new_image']       =    'uploads/staff/document/' . $time . $_FILES['file']['name'];
                    $config['thumb_marker']    = '';
                    //$product_small_image=thumb_'.$time."_".$_FILES['small_image']['name'];

                }
                $arr = array(
                    'Status' => "Success",
                    'data' => $uploadfile,
                    "msg" => "profile photo"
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
    public function uploadstaffProfilepicture()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            if ($_FILES['file']['name'] != '') {

                if (!is_dir('uploads/staff/Profile_picture/')) {
                    mkdir('uploads/staff/Profile_picture/', 0777);
                }
                $time = time();
                $config['upload_path'] = 'uploads/staff/Profile_picture/';
                $config['file_name'] = $time . $_FILES['file']['name'];
                $uploadfile = $config['file_name'];
                $config['allowed_types'] = 'gif|jpg|png|bmp|jpeg|pdf';
                $config['image_library'] = 'gd2';
                $config['overwrite'] = TRUE;
                $config['encrypt_name'] = FALSE;
                $config['remove_spaces'] = FALSE;

                $this->load->library('upload', $config);

                if (!is_dir($config['upload_path'])) die("THE UPLOAD DIRECTORY DOES NOT EXIST");
                if (!$this->upload->do_upload('file')) {
                } else {

                    $this->upload->initialize($config);

                    $source_image = realpath('uploads/staff/Profile_picture/' . $uploadfile);
                    $config['image_library']   = 'gd2';
                    $config['source_image']    = $source_image;
                    $config['create_thumb']    = TRUE;
                    $config['maintain_ratio']  = FALSE;
                    $config['new_image']       =    'uploads/staff/Profile_picture/' . $time . $_FILES['file']['name'];
                    $config['thumb_marker']    = '';
                    //$product_small_image=thumb_'.$time."_".$_FILES['small_image']['name'];
                }
                $arr = array(
                    'Status' => "Success",
                    'data' => $uploadfile,
                    "msg" => "profile photo"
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

    public function stafflist()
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
                $totalRows = $this->Common_model->getTotalRowsWithconduction('staff', array('fk_branchID'=>$branchID,'status'=>'Active'));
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
                        //echo $offset; exit;
                        if ($data = $this->Staff_model->stafflist($branchID, $offset, $perPage)) {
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

    public function staffsearchbyRole()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $RoleID = $this->input->get('role_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['ID'];
                $totalRows = $this->Staff_model->getTotalRowsofstaff($branchID, $RoleID);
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
                        if ($data = $this->Staff_model->fetchstafftable($branchID, $offset, $perPage, $RoleID)) {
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

    public function staffsearchbyKeywords()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $key = $this->input->get('key');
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
                $totalRows = $this->Staff_model->getTotalRowsofstaffbykeyword($branchID, $key);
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
                        if ($data = $this->Staff_model->fetchstafftable($branchID, $offset, $perPage, $role = null, $key)) {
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

    public function editstaffbasicdetails()
    {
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
                $params = $this->input->post();
                // print_r($params);exit;
                $id = $params["staff_id"];
                $email = $params["email"];
                if (empty($params["emp_number"]) || empty($params["role"]) || empty($params["f_name"]) || empty($params["gender"]) || empty($params["dob"]) || empty($email)) {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => REQUIRED_FIELD);
                } else {
                    $check_uniqueEmail = array('email' => $email, 'fk_branchID' => $branchID);
                    $check_uniqueEmp = array('employee_id' => $params['emp_number'], 'fk_branchID' => $branchID);
                    if ($data = $this->Common_model->checkIsExistEdit('staff', $check_uniqueEmp, $id)) {
                        echo json_encode(array('status' => 'failed', 'msg' => 'Employee number is Already Exist'));
                        exit;
                    } elseif ($data = $this->Common_model->checkIsExistEdit('staff', $check_uniqueEmail, $id)) {
                        echo json_encode(array('status' => 'failed', 'msg' => 'This Email ID Already Exist'));
                        exit;
                    } else {
                        $data_insert = array(
                            'fk_roleid'     => $params["role"],
                            'qualification'     => $params["education"],
                            'employee_id'     => $params["emp_number"],
                            'department'     => $params["department"],
                            'designation'     => $params["designation"],
                            'name'             => $params["f_name"],
                            'shift_id' => is_array($params['shift_id']) ? implode(',', $params['shift_id']) : $params['shift_id'],
                            'contact_no'     => $params["contact_no"],
                            'email'         => $email,
                            'dob'             => date("Y-m-d", strtotime($params["dob"])),
                            'date_of_joining'         => date("Y-m-d", strtotime($params["doj"])),
                            'address'                 => $params["address"],
                            'surname'                 => $params["l_name"],
                            'pan_no' => $this->input->post('pan_no'),
                            'adhar_no' => $this->input->post('adhar_no'),
                            'gender'                 => $params["gender"],
                            'image'                 => $params["file"],
                            'blood_group'            => $params["bloodGroup"],
                        );

                        if ($image = $this->Common_model->getimagebyID('image', 'staff', array('id' => $id))) {
                            if ($image[0]['image'] != " " || $image[0]['image'] != NULL) {
                                if ($params['file'] != $image[0]['image']) {
                                    $fileToDelete = 'uploads/staff/Profile_picture/' . $image[0]['image'];
                                    if (file_exists($fileToDelete)) {
                                        unlink($fileToDelete);
                                    }
                                }
                            }
                        }
                        $checkUpdate = false;
                        if ($staffID = $this->Common_model->data_update('staff', $data_insert, array('id' => $id))) {
                            $checkUpdate = true;
                        }

                        if ($checkUpdate) {
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => array('staff_id' => $id), "msg" => "Step 1 Basic Information updated");
                        } else {
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => array('staff_id' => $id), "msg" => "No changes");
                        }
                    }
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function editstaffExperience()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params = $this->input->post();
            $header = $this->input->request_headers();
            if (!empty($params)) {
                if (empty($params['experience'])) {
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
                        $staffID = $params['staff_id'];
                        $checkUpdate = false;
                        // if($image = $this->Common_model->getimagebyID('image','staff_experince',array('fk_staffID'=>$staffID))){
                        //     if(count($image) > 0){
                        //         foreach($image as $doc){
                        //             if($doc['image'] != " " || $doc['image'] != NULL){
                        //                 $fileToDelete = 'uploads/staff/document/' . $doc['image'];
                        //                 if (file_exists($fileToDelete)) {
                        //                     unlink($fileToDelete);
                        //                 } 
                        //             }
                        //         }
                        //     }
                        // }
                        $deleteID = $this->Staff_model->editexperiance($staffID);
                        foreach ($params['experience'] as $key => $value) {
                            $data = array(
                                'name' => $value['name'],
                                'from_date' => $value['from'],
                                'to_date' => $value['to'],
                                'image' => $value['image'],
                                'fk_branchID' => $branchID,
                                'fk_staffID' => $staffID,
                            );
                            if ($subjectID = $this->Common_model->data_insert('staff_experince', $data)) {
                                $data = array(
                                    "steps" => "2"
                                );
                                $this->Common_model->data_update('staff', $data, array("id" => $staffID));
                                $checkUpdate = true;
                            }
                        }
                        if ($checkUpdate) {
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => array('staff_id' => $staffID), "msg" => "Step 2 Work Experence updated");
                        } else {
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => array('staff_id' => $staffID), "msg" => "No changes");
                        }
                    } catch (Exception $e) {
                        http_response_code('401');
                        echo json_encode(array("status" => false, "message" => $e->getMessage()));
                        exit;
                    }
                }
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
            echo json_encode($arr);
        }
    }

    public function editstaffpayroll()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            //$params_new   = json_decode(file_get_contents('php://input'), true);
            $allowances =   $this->input->post('Allowances');
            $dedection = $this->input->post('Dedection');
            $allowancesArr = json_decode($allowances, true);
            $dedectionArr = json_decode($dedection, true);
            $allowance_dedection_array = array_merge($allowancesArr, $dedectionArr);
            $header = $this->input->request_headers();
            $basic_pay = $this->input->post('basic_pay');
            $declarationPERyear = $this->input->post('declarationPERyear');
            $amount = $this->input->post('amount');
            $salary_type = $this->input->post('salary_type');
            $type = $this->input->post('type');
            $id = $this->input->post('staff_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                //echo $params["type"];exit;
                if ($type == "Permanent") {
                    $data_insert = array(
                        'fk_branchID'     => $branchID,
                        'basic_pay'             => $basic_pay,
                        'it_declarationPERyear'     => $declarationPERyear,
                        'net_amount'                 => $amount,
                        'type'    => $type
                    );
                } elseif ($type == "Nonpermanent") {
                    $data_insert = array(
                        'fk_branchID'     => $branchID,
                        'net_amount'     => $basic_pay,
                        'type'            => $type,
                        'salary_type'    => $salary_type
                    );
                }
                if ($data = $this->Staff_model->editpayroll($data_insert, $allowance_dedection_array, $id, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => array('staff_id' => $id), "msg" => "Step 1 Basic Information updated");
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => array('staff_id' => $id), "msg" => "No changes");
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function teacherdropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            // $params   = $this->input->post();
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
                if ($data = $this->Staff_model->fetchTeacherdropdown($branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data,);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
        echo json_encode($arr);
    }

    public function getbasicdetailsbyID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('staff_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Staff_model->getstaffdetails1($id, $branchID)) {
                    http_response_code('200');
                    // $arr = array('Status' => "Success",'data' => $data,"msg" => "Fees sdd type data");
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

    public function getworkexperencebyID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('staff_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Staff_model->getstaffdetails2($id, $branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                    //$arr = array('Status' => "Success",'data' => $data,"msg" => "Fees sdd type data");
                } else {
                    $data = [];
                    echo json_encode($data);
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            //echo json_encode($arr);
        }
    }

    public function getpayrollbyID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('staff_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }

                if ($data = $this->Staff_model->getstaffdetails3($id, $branchID)) {
                    $allowances = $this->Staff_model->getStaffAllowances($id, 'Allowances');
                    $dedection = $this->Staff_model->getStaffAllowances($id, 'Dedection');
                    $arr = array('Status' => "Success", 'data' => $data, 'allowances' => $allowances, 'dedection' => $dedection);
                } else {
                    $allowances = $this->Common_model->fetch_all_table_new('setting_payroll_allowances_dedection', array('fk_branchID' => $branchID, 'type' => 'Allowances'));
                    $dedection = $this->Common_model->fetch_all_table_new('setting_payroll_allowances_dedection', array('fk_branchID' => $branchID, 'type' => 'Dedection'));
                    $arr = array('Status' => "Failed", 'data' => [], 'allowances' => $allowances, 'dedection' => $dedection);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function uploadstaffbyCSV()
    {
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
                if (isset($_FILES["file"]) && !empty($_FILES['file']['name'])) {
                    $ext = pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION);
                    if ($ext == 'csv') {
                        $file = $_FILES['file']['tmp_name'];
                        $this->load->library('CSVReader');
                        $result = $this->csvreader->parse_file($file);
                        // echo "<pre>";
                        // print_r($result);exit;
                        $validationPassed = true;
                        foreach ($result as $key => $val) {
                            // echo$val['email'];exit;
                            if (empty($val["emp_number"]) || empty($val["role"]) || empty($val["f_name"]) || empty($val["gender"]) || empty($val["dob"]) || empty($val['email'])) {
                                $validationPassed = false;
                                break;
                            }
                        }
                        if ($validationPassed) {
                            if (!empty($result)) {
                                foreach ($result as $key => $val) {
                                    $check_uniqueEmp = array('employee_id' => $val['emp_number'], 'fk_branchID' => $branchID);
                                    if ($data = $this->Common_model->checkIsExist('staff', $check_uniqueEmp)) {
                                        echo json_encode(array('status' => 'failed', 'msg' => 'Employee number is Already Exist'));
                                        exit;
                                    } else {
                                        $user_password = get_random_password(10, 10, true);
                                        $data_insert = array(
                                            'password'         => password_hash($user_password, PASSWORD_DEFAULT),
                                            'fk_roleid'     => $val["role"],
                                            'employee_id'     => $val["emp_number"],
                                            'shift_id'         => $val["shift_id"],
                                            'department'     => $val["department"],
                                            'designation'     => $val["designation"],
                                            'name'             => $val["f_name"],
                                            'contact_no'     => $val["contact_no"],
                                            'email'         => $val["email"],
                                            'dob'             => date("Y-m-d", strtotime($val["dob"])),
                                            'date_of_joining'         => date("Y-m-d", strtotime($val["doj"])),
                                            'address'                 => $val["address"],
                                            'surname'                 => $val["l_name"],
                                            'gender'                 => $val["gender"],
                                            'blood_group'            => $val["bloodGroup"],
                                            'fk_branchID'            => $branchID,
                                            'is_active'             => 1
                                        );
                                        if ($staffID = $this->Staff_model->add_staff($data_insert, $branchID)) {
                                            $data_insert['ID'] = $staffID;
                                            $data_insert['Password'] = $user_password;
                                            http_response_code('200');
                                            $arr = array('Status' => "Success", 'data' => $data_insert, "msg" => "staff added successfully");
                                        } else {
                                            $arr = array('Status' => "Exist", 'data' => [], "msg" => "Email already exist");
                                        }
                                    }
                                }
                            } else {
                                http_response_code('500');
                                $arr = array('Status' => "Failed", 'data' => [], "msg" => "please enter all field");
                            }
                        } else {
                            http_response_code('500');
                            $arr = array(
                                'Status' => "Failed",
                                'data' => [],
                                "msg" => "All mandatory Fileds are requireds"
                            );
                        }
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "please upload a csv file");
                    }
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "please choose a file");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getLastStaffEMPnumber()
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
                if ($data = $this->Staff_model->getLastStaffEMPnumber($branchID)) {
                    // print_r($data);exit;
                    $newEMPnumber = $data['employee_id'] + 1;
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $newEMPnumber);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
        echo json_encode($arr);
    }

    public function updateStaffPassword()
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
                    $params   = json_decode(file_get_contents('php://input'), true);
                    $staff_id = $params['staff_id'];
                    $new_passwod = $params['new_passwod'];
                    //print_r($_POST); exit;
                    $newPassword = array(
                        'password' => password_hash($new_passwod, PASSWORD_DEFAULT),
                    );
                    if ($this->Staff_model->updateStaffPassword($newPassword, $staff_id, $branchID)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'message' => 'Password Updated');
                    } else {
                        $arr = array('Status' => "failed", 'message' => 'Ohh Someting Went Wrong');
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
    public function staff_deactive($staff_id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') 
                {
                    $arr=array('status'=>'Deactive');
                    if($this->Common_model->data_update('staff',$arr,array('id'=>$staff_id)))
                    {
                      $arr = array('Status' => "Success", 'message' => 'Staff Deactivated Successfully');
                    }else{
                       $arr = array('Status' => "failed", 'message' => '!ohh Someting Went Wrong');
                    }
                }else{
                    http_response_code('401');
                    $arr = array('Status' => "failed", 'message' => "You Don't have this Permission");
                }
                
                
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function getStaffShiftByStaffId()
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
                $branchID=4;
                $staff_id=$this->input->get('staff_id');
                if($data=$this->Staff_model->getStaffShiftByStaffId($staff_id)){
                    $arr = $data;
                }else{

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
    
    
}
