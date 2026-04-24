<?php
if(!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
require_once APPPATH . '/libraries/CreatorJwt.php';

class Library extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Common_model');
        $this->load->model('Library_model');
        $this->load->model('Student_model');
        $this->load->model('FeesCollection_model');
        $this->load->helper('main_helper');
        $this->load->model('Notification_model');
        $this->load->model('Branch_model');
        $this->load->helper('notification_helper');
    }
    /*------------------------------------------TESTED OK---------------------------------------------**/
    public function addBook()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $branchID = $jwtData['ID'];
                    } else {
                        $branchID = $jwtData['branchID'];
                    }
                    $barcode = $params['barcode'];
                    if ($params['barcode'] == '') {
                        $barcode = generate_barcode();
                    }
                    $data = array(
                        'book_title' => $params['title'],
                        'author' => $params['author'],
                        'publish' => $params['publisher'],
                        'total_qty' => $params['quantity'],
                        'available_qty' => $params['quantity'],
                        'perunitcost' => $params['price'],
                        'fine_amount' => $params['fine'],
                        'subject' => $params['subject_id'],
                        'barcode' => $barcode,
                        'class' => $params['class_id'],
                        'fk_category_id' => $params['cat_id'],
                        'fk_branchID' => $branchID,
                        'is_active' => 'yes',
                    );
                    if ($inserted_id = $this->Common_model->data_insert('books', $data)) {
                        $data['id'] = $inserted_id;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            "msg" => "books added Successfully"
                        );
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

    /*------------------------------------------TESTED OK---------------------------------------------**/
    public function uploadcsv()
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
                            if (empty($val['title']) || empty($val['quantity']) || empty($val['price']) || empty($val['author'])) {
                                $validationPassed = false;
                                break;
                            }
                        }
                        if ($validationPassed) {
                            if (!empty($result)) {
                                foreach ($result as $key => $val) {
                                    $barcode = $val['barcode'];
                                    if ($val['barcode'] == '') {
                                        $barcode = generate_barcode();
                                    }
                                    $books = array(
                                        'book_title' => $val['title'],
                                        'author' => $val['author'],
                                        'publish' => $val['publisher'],
                                        'total_qty' => $val['quantity'],
                                        'available_qty' => $val['quantity'],
                                        'perunitcost' => $val['price'],
                                        'fine_amount' => $val['fine'],
                                        'subject' => $this->input->post('subject_id'),
                                        'barcode' => $barcode,
                                        'class' => $this->input->post('class_id'),
                                        'fk_category_id' => $this->input->post('cat_id'),
                                        'fk_branchID' => $branchID,
                                        'is_active' => 'yes',
                                    );
                                    if ($data = $this->Common_model->data_insert('books', $books)) {
                                        http_response_code('200');
                                        $arr = array(
                                            'Status' => "Success",
                                            'data' => $data,
                                            "msg" => "books added Successfully"
                                        );
                                    } else {
                                        http_response_code('500');
                                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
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
                                "msg" => "Validation failed for Books"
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
    /*------------------------------------------TESTED OK---------------------------------------------**/
    public function editbook()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $_POST;
            $id             = $params['id'];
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
                    $cat_arr = array(
                        'book_title' => $params['title'],
                        'author' => $params['author'],
                        'publish' => $params['publisher'],
                        'total_qty' => $params['quantity'],
                        'perunitcost' => $params['price'],
                        'fine_amount' => $params['fine'],
                        'subject' => $params['subject_id'],
                        'barcode' => $params['barcode'],
                        'class' => $params['class_id'],
                        'fk_category_id' => $params['cat_id']
                    );
                    //print_r($cat_arr);exit;
                    if ($data = $this->Common_model->data_update('books', $cat_arr, array('id' => $id))) {
                        $cat_arr['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$cat_arr], "msg" => "Books updated Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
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
    /*------------------------------------------TESTED OK END ---------------------------------------------**/
    /*------------------------------------------TESTED OK START---------------------------------------------**/

    public function booksShowdata()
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
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->showalldata('books', $id, $branchID)) {
                    http_response_code('200');
                    //$arr = array('Status' => "Success",'data' => $data,"msg" => "books data");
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
    /*------------------------------------------TESTED OK END ---------------------------------------------**/
    /*------------------------------------------TESTED OK START---------------------------------------------**/
    public function booktable()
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
                $totalRows = $this->Common_model->getTotalRows('books', $branchID);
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
                        if ($data = $this->Library_model->fetchbooktable($branchID, $offset, $perPage)) {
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

    public function deletebooks($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('books', array('id' => $id))) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        "msg" => "Data deleted Successfully"
                    );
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
    /*------------------------------------------TESTED OK START addBookCategory---------------------------------------------**/
    public function addBookCategory()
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
                    $data = array(
                        'name' => $params['title'],
                        'fk_branchID' => $branchID,
                    );
                    if ($inserted_id = $this->Common_model->data_insert('book_category', $data)) {
                        $cat_arr['id'] = $inserted_id;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $cat_arr,
                            "msg" => "books category added Successfully"
                        );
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
    /*------------------------------------------TESTED OK START editBookCategory---------------------------------------------**/
    public function editBookCategory()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $_POST;
            $id             = $params['id'];
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $cat_arr = array(
                        'name' => $params['title'],
                    );
                    if ($data = $this->Common_model->data_update('book_category', $cat_arr, array('id' => $id))) {
                        $cat_arr['id'] = $id;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$cat_arr], "msg" => "Books category updated Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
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
    /*------------------------------------------TESTED OK START bookCategoryShowdata---------------------------------------------**/
    public function bookCategoryShowdata()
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
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->showalldata('book_category', $id, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "books category data");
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
    /*------------------------------------------TESTED OK START BookCategorytable---------------------------------------------**/
    public function BookCategorytable()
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
                $totalRows = $this->Common_model->getTotalRows('book_category', $branchID);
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
                        if ($data = $this->Common_model->fetchfrontofficetable('book_category', $branchID, $offset, $perPage)) {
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
    /*------------------------------------------TESTED OK START deleteBookCategory---------------------------------------------**/
    public function deleteBookCategory($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('book_category', array('id' => $id))) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        "msg" => "Data deleted Successfully"
                    );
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
    /*------------------------------------------TESTED OK START bookCategorydropdown---------------------------------------------**/
    public function bookCategorydropdown()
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
                if ($data = $this->Common_model->getdropdown('book_category', $branchID, 'id', 'name')) {
                    http_response_code('200');
                    echo json_encode($data);
                } else {
                    http_response_code('500');
                    echo json_encode($data = array());
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    /*------------------------------------------TESTED OK START studenttableForLibrary---------------------------------------------**/
    public function studenttableForLibrary()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $classID = $this->input->get('cID');
            $sectionID = $this->input->get('sID');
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
                $academy_session_id = $this->input->get('session_id');
                $totalRows = $this->Student_model->getstudentTotalRows($branchID, $classID, $sectionID, $academy_session_id);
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
                        if ($data = $this->Library_model->fetchstudenttablefoLibrary($branchID, $offset, $perPage, $classID, $sectionID)) {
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
    /*------------------------------------------TESTED OK START studentsearchByNameID---------------------------------------------**/
    public function studentsearchByNameID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $libraryID = $this->input->get('id');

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
                if ($libraryID != '') {
                    if ($data = $this->Library_model->studentlistforlibrary($branchID, $libraryID)) {
                        http_response_code('200');
                        echo  json_encode($data);
                        exit;
                    } else {
                        http_response_code('200');
                        echo  json_encode([]);
                        exit;
                    }
                } else {
                    http_response_code('200');
                    echo  json_encode([]);
                    exit;
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function addmembershipforStudent()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            $id = $params['id'];
            if (empty($params['library_num'])) {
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
                    $data = array(
                        'library_card_no'  => $params['library_num'],
                        'member_type'  => 'student',
                        'member_id'  => $params['id'],
                        'is_active' => 'yes',
                    );
                    if ($data = $this->Common_model->data_insert('libarary_members', $data)) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            "msg" => "Library Number added Successfully"
                        );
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

    public function removemembershipforStudent($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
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
                if ($data = $this->Common_model->data_remove('libarary_members', array('id' => $id))) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        "msg" => "Membership removed Successfully"
                    );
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
    /*------------------------------------------TESTED OK START booksearchBybookname---------------------------------------------**/
    public function booksearchBybookname()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $book = $this->input->get('book');
            $mermber_id = $this->input->get('mermber_id');
            $catID = $this->input->get('catID');
            $subID = $this->input->get('sID');
            $classID = $this->input->get('cID');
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
                $assignedBookIds = $this->Library_model->getAssignedBook($mermber_id, $branchID);
                if ($data = $this->Library_model->libraryBooklist($branchID, $book, $catID, $subID, $classID, $mermber_id, $assignedBookIds)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    http_response_code('200');
                    echo json_encode([]);
                    exit;
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    /*------------------------------------------TESTED OK START issueLibrarybook---------------------------------------------**/
    public function issueLibrarybook()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $post_data   = json_decode(file_get_contents('php://input'), true);
            $params = $post_data['arg'];
            //print_r($params);exit;
            $header = $this->input->request_headers();
            if (!empty($params)) {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $member_id = $params['member_id'];
                    $issue_status = true;
                    $totalBooksIssued = count($params['books']);
                    $getReturnDate =  $this->Library_model->returnDate($branchID);
                    foreach ($params['books'] as $value) {
                        $bookID = $value['id'];
                        $availableBooks = $value['available_qty'];
                        $data = array(
                            'book_id' => $bookID,
                            'return_date' => $value['return_date'],
                            'issue_date' => date('Y-m-d'),
                            'is_returned' => 'no',
                            'member_id' => $member_id,
                            'is_active'  => 'yes',
                            'fk_branchId' => $branchID,
                        );
                        if ($availableBooks === 0) {
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, this book is not available");
                            $issue_status = false;
                        } else {
                            if ($this->Library_model->bookissue($data, $member_id, $branchID)) {
                                $currentQyt = $availableBooks - 1;
                                $bookData = array(
                                    'available_qty' => $currentQyt,
                                );
                                if ($this->Common_model->data_update('books', $bookData, array('id' => $bookID))) {
                                }
                            } else {
                                $issue_status = false;
                                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                            }
                        }
                    }
                    if ($issue_status) {
                        $branchName = $this->Branch_model->getBranchDetails($branchID);
                        $student_token = $this->Notification_model->getpushNotificationStudentAndNameById($branchID, $member_id);
                        if (count($student_token) > 0) {
                            if(!empty($student_token[0]['device_token'])){
                                $title = "Book Collected From Library";
                                $studentName = $student_token[0]['full_name'];
                                $date = date('Y-m-d');
                                $returnDate = $getReturnDate;
                                $message = "Dear Parent,\n\n";
                                $message .= "This is to inform you that your student, $studentName, has collected $totalBooksIssued books from the library on $date. ";
                                $message .= "The return date for these books is $returnDate.\n\n";
                                $message .= "Thank you.\n\nSincerely,\n";
                                $message .= $branchName[0]['branch_name'] ? "library department of " . $branchName[0]['branch_name'] : "Library";
                                pushnotificationCommunication($title, $message, $student_token[0]['device_token'], 'NoticeBoard', $branchID);
                            }
                        }
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            "msg" => "Book issued Successfully"
                        );
                    } else {
                        $issue_status = false;
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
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
    }


    /*------------------------------------------TESTED OK START returnedLibrarybook---------------------------------------------**/
    public function returnedLibrarybook()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $post_data   = json_decode(file_get_contents('php://input'), true);
            $params = $post_data['arg'];

            $header = $this->input->request_headers();
            $books = json_decode($params['books'], true);
            $total_books = count($books);
            if (!empty($params)) {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                        $role_type = 'Branch_manager';
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                        $role_type = 'Employee';
                    }
                    $active_session= $jwtData['active_session'];
                    $studentID = $params['member_id']; 
                    $fees_recipt_id = '';
                    if ($params['fine']) {
                        $payment_reciept = array(
                            'receipt_no' => receiptNumber($branchID),
                            'Fees_info' => 'Libary Book late Fine',
                            'fees_discount' => 0,
                            'receipt_amount' => $params['amount'],
                            'receipt_date' => date('Y-m-d'),
                            'recived_by' => $staffID,
                            'role_type' => $role_type,
                            'fk_student_id' => $studentID,
                            'academy_session_id' => $active_session,
                            'fk_branchID' => $branchID,
                            'receipt_type' => 'book_late_fine',
                            'payment_status' => 'paid',
                        );
                        if ($fees_recipt_id = $this->FeesCollection_model->add_receipt_transction($payment_reciept)) {
                            http_response_code('200');
                            $arr = array('Status' => "Success", "data" => $payment_reciept);
                        } else {
                            http_response_code('400');
                            $arr = array('Status' => "failed", "data" => []);
                        }
                    }
                    foreach ($books as $value) {
                        $bookID = $value['id'];
                        $book_issueID = $value['book_issues_id'];
                        if ($params['fine'] && $value['totalfine'] > 0 && $fees_recipt_id != '') {
                            $libary_fine = array(
                                'fine_amount' => $value['totalfine'],
                                'fk_receipt_id' => $fees_recipt_id,
                                'fk_bookIssed_id' => $book_issueID,
                                'fk_branch_id' => $branchID
                            );
                            $this->Common_model->data_insert('libary_fine', $libary_fine);
                        }
                        $data = array(
                            'is_returned' => '1',
                            'is_active'  => 'no',
                            'retured_by_user' => date('Y-m-d')
                        );


                        if ($this->Library_model->bookreturn($data, $branchID, $book_issueID)) {
                            if ($bookdata = $this->Common_model->showalldata('books', $value['id'], $branchID)) {
                                $availableBooks = $bookdata[0]['available_qty'];
                                $currentQyt = $availableBooks + 1;
                                $bookData = array(
                                    'available_qty' => $currentQyt,
                                );
                                if ($this->Common_model->data_update('books', $bookData, array('id' => $bookID))) {
                                    $branchName = $this->Branch_model->getBranchDetails($branchID);
                                    $student_token = $this->Notification_model->getpushNotificationStudentAndNameById($branchID, $studentID);
                                    if (count($student_token) > 0) {
                                        if(!empty($student_token[0]['device_token'])){
                                            $title = "Book Returned";
                                            $studentName = $student_token[0]['full_name'];
                                            $returnDate = date('Y-m-d');
                                            $message = "Dear Parent,\n\n";
                                            $message .= "This is to inform you that your student, $studentName, has returned $total_books books to the library on $returnDate. ";
                                            // $message .= "The return date for these books is $returnDate.\n\n";

                                            if ($params['fine'] == true) {
                                                $fineAmount = $params['amount'];
                                                $receiptNumber = $payment_reciept['receipt_no'];
                                                $message .= "Additionally, a fine of $fineAmount has been imposed for late return. ";
                                                $message .= "The receipt number for the fine payment is $receiptNumber.\n\n";
                                            }

                                            $message .= "Thank you.\n\nSincerely,\n";
                                            $message .= $branchName[0]['branch_name'] ? "Library Department of " . $branchName[0]['branch_name'] : "Library";
                                            pushnotificationCommunication($title, $message, $student_token[0]['device_token'], 'NoticeBoard', $branchID);
                                        }
                                    }
                                    
                                    http_response_code('200');
                                    $arr = array(
                                        'Status' => "Success",
                                        'data' => $bookID,
                                        "msg" => "Book issued Successfully"
                                    );
                                }
                            } else {
                                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                            }
                        } else {
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                        }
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

    public function searchStudentandBook()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $sectionID = $this->input->get('section_id');
            $classID = $this->input->get('class_id');
            $start_date = $this->input->get('start_date');
            $end_date = $this->input->get('end_date');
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
                $totalRows = $this->Library_model->getTotalRowsofStudentwithBook($branchID, $classID, $sectionID, $start_date, $end_date);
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
                        $header = $this->input->request_headers();
                        if ($data = $this->Library_model->libraryBooklistofStudent($branchID, $offset, $perPage, $classID, $sectionID, $start_date, $end_date)) {

                            foreach ($data as &$book) {
                                $returnDate = strtotime($book['return_date']);
                                $issueDate = strtotime($book['issue_date']);
                                $currentDate = time();

                                if ($returnDate < $currentDate) {
                                    $daysLate = floor(($currentDate - $returnDate) / (60 * 60 * 24));
                                    $fineAmount = floatval($book['fine_amount']);
                                    $totalFine = $fineAmount * $daysLate;
                                    $book['day_late'] = $daysLate;
                                    $book['totalfine'] = $totalFine;
                                } else {
                                    $book['day_late'] = "0";
                                    $book['totalfine'] = "0";
                                }
                            }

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

    public function notissuedBooklistbyID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            $studentID = $params['id'];
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                if ($bookid = $this->Library_model->issuedbooklistID($studentID, $branchID)) {
                    $issued_Book = array();
                    foreach ($bookid as $key => $val) {
                        array_push($issued_Book, $val['book_id']);
                    }
                    if ($notIssuedBooks = $this->Library_model->notissuedbooklist($issued_Book, $branchID)) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $notIssuedBooks,
                            "msg" => "Not Issued book list"
                        );
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "no books left");
                    }
                } else {
                    if ($data = $this->Library_model->allbooklist($studentID, $branchID)) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            "msg" => "Issued book list"
                        );
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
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

    public function issuedBookList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            //$params   = json_decode(file_get_contents('php://input'), true);
            //$params = $_POST;
            $studentID = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                if ($data = $this->Library_model->issuedbooklist($studentID, $branchID)) {
                    // print_r($data);exit;
                    foreach ($data as &$book) {
                        $returnDate = strtotime($book['return_date']);
                        $issueDate = strtotime($book['issue_date']);
                        $currentDate = time();
                        if ($returnDate < $currentDate) {
                            $daysLate = floor(($currentDate - $returnDate) / (60 * 60 * 24));
                            $fineAmount = floatval($book['fine_amount']);
                            $totalFine = $fineAmount * $daysLate;
                            $book['day_late'] = $daysLate;
                            $book['totalfine'] = $totalFine;
                        } else {
                            $book['day_late'] = "0";
                            $book['totalfine'] = "0";
                        }
                    }
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        "msg" => "Issued book list"
                    );
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [], "msg" => "No Books Assigned");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function yeardropdownforLibrary()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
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
                if ($data = $this->Library_model->fetchyeardropdown($branchID)) {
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
            echo json_encode($arr);
        }
    }

    public function monthdropdownforLibrary()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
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
                if ($data = $this->Library_model->fetchmonthdropdown($params['year'], $branchID)) {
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
            echo json_encode($arr);
        }
    }

    public function studentMemberId()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $barcode = $this->input->get('barcode');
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
                if ($data = $this->Library_model->libraryIDbyBarcode($barcode, $branchID)) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => NO_DATA_FOUND
                    );
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    /*------------------------------------------TESTED OK START bookSearchByBarCode---------------------------------------------**/
    public function bookSearchByBarCode()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $barcode = $this->input->get('barcode');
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
                if ($data = $this->Library_model->bookbyBarcode($barcode, $branchID)) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => NO_DATA_FOUND
                    );
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function memberDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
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
                $class_id = $this->input->get("class");
                $section_id = $this->input->get("section");
                if ($student_data = $this->Library_model->memberDropdown($branchID, $class_id, $section_id)) {
                    http_response_code('200');
                    echo json_encode($student_data);
                    exit;
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "Failed", "data" => []);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
}
