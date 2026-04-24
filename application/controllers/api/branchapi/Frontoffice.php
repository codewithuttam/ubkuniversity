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
class Frontoffice extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Frontoffice_model');
        $this->load->model('Common_model');
        $this->load->model('Gallery_model');
    }

    //--------------------------------------ADDMISSION ENQUIRY----------------------------------------------// 
    public function addenquiry()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
            if ($auth === '') {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => "Authorization header missing"));
                exit;
            }
            $name = isset($params['name']) ? trim($params['name']) : '';
            $phone_raw = isset($params['phone']) ? preg_replace('/\s+/', '', $params['phone']) : '';
            $source = isset($params['source']) ? trim($params['source']) : '';
            if ($name === '' || $phone_raw === '' || $source === '') {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($auth);
                    if ($jwtData['role'] == 'school') {
                        $branchID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                    } else {
                        $staffID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                        $branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
                    }
                    if ($branchID <= 0) {
                        http_response_code('400');
                        echo json_encode(array("status" => false, "message" => "invalid branch id"));
                        exit;
                    }
                    if (!preg_match('/^\+?[0-9]{7,15}$/', $phone_raw)) {
                        http_response_code('400');
                        echo json_encode(array("status" => false, "message" => "invalid phone number"));
                        exit;
                    }
                    $email = isset($params['email']) ? trim($params['email']) : '';
                    if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254)) {
                        http_response_code('400');
                        echo json_encode(array("status" => false, "message" => "invalid email format"));
                        exit;
                    }
                    $address = isset($params['address']) ? trim($params['address']) : '';
                    $reference = isset($params['reference']) ? trim($params['reference']) : '';
                    $date = isset($params['date']) ? trim($params['date']) : '';
                    $description = isset($params['description']) ? trim($params['description']) : '';
                    $follow_up_date = isset($params['next_follow_date']) ? trim($params['next_follow_date']) : '';
                    $note = isset($params['note']) ? trim($params['note']) : '';
                    $class = isset($params['class']) ? trim($params['class']) : '';
                    $num_child = isset($params['num_child']) ? intval($params['num_child']) : 0;
                    if ($num_child < 0) {
                        $num_child = 0;
                    }
                    $userDetails = array(
                        'name'             => $name,
                        'contact'         => $phone_raw,
                        'address'         => $address,
                        'reference'     => $reference,
                        'date'             => $date,
                        'description'     => $description,
                        'follow_up_date' => $follow_up_date,
                        'note'             => $note,
                        'source'         => $source,
                        'email'         => $email,
                        'class'         => $class,
                        'no_of_child'     => $num_child,
                        'status'         => 'active',
                        'fk_branchID' => $branchID
                    );
                    if ($data = $this->Frontoffice_model->common_insert_frontoffice('enquiry', $userDetails)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => array('id' => $data), "msg" => "Addmission enquiry data added Successfully");
                    } else {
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

    public function editenquiry()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
            if ($auth === '') {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => "Authorization header missing"));
                exit;
            }
            $id_raw = isset($params['id']) ? $params['id'] : 0;
            $id = is_numeric($id_raw) ? intval($id_raw) : 0;
            $name = isset($params['name']) ? trim($params['name']) : '';
            $phone_raw = isset($params['phone']) ? preg_replace('/\s+/', '', $params['phone']) : '';
            $source = isset($params['source']) ? trim($params['source']) : '';
            if ($id <= 0 || $name === '' || $phone_raw === '' || $source === '') {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($auth);
                    $branchID = 0;
                    if ($jwtData['role'] == 'school') {
                        $branchID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                    } else {
                        $branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
                    }
                    if ($branchID <= 0) {
                        http_response_code('400');
                        echo json_encode(array("Status" => "Failed", "data" => [], "msg" => "invalid branch id"));
                        exit;
                    }
                    if (!preg_match('/^\+?[0-9]{7,15}$/', $phone_raw)) {
                        http_response_code('400');
                        echo json_encode(array("Status" => "Failed", "data" => [], "msg" => "invalid phone number"));
                        exit;
                    }
                    $email = isset($params['email']) ? trim($params['email']) : '';
                    if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254)) {
                        http_response_code('400');
                        echo json_encode(array("Status" => "Failed", "data" => [], "msg" => "invalid email format"));
                        exit;
                    }
                    $cat_arr = array(
                        'name'             => $name,
                        'contact'         => $phone_raw,
                        'address'         => isset($params['address']) ? trim($params['address']) : '',
                        'reference'     => isset($params['reference']) ? trim($params['reference']) : '',
                        'date'             => isset($params['date']) ? trim($params['date']) : '',
                        'description'     => isset($params['description']) ? trim($params['description']) : '',
                        'follow_up_date' => isset($params['next_follow_date']) ? trim($params['next_follow_date']) : '',
                        'note'             => isset($params['note']) ? trim($params['note']) : '',
                        'source'         => $source,
                        'email'         => $email,
                        'assigned'         => isset($params['assigned']) ? trim($params['assigned']) : '',
                        'class'         => isset($params['class']) ? trim($params['class']) : '',
                        'no_of_child'     => isset($params['num_child']) ? max(0, intval($params['num_child'])) : 0,
                        'status'         => 'active',
                    );
                    if ($data = $this->Frontoffice_model->update_frontoffice('enquiry', $cat_arr, array('id' => $id, 'fk_branchID' => $branchID))) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$cat_arr], "msg" => "Addmission enquiry updated Successfully");
                    } else {
                        http_response_code('400');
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

    public function enquirytablelist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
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
                $totalRows = $this->Frontoffice_model->getTotalRows('enquiry', $branchID);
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
                        if ($data = $this->Frontoffice_model->fetchenquirytable($branchID, $offset, $perPage)) {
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
    public function addstudentfromEnquiry()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $id = $this->input->get('enquiry_id');
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->fetch_all_table_new('enquiry', array('id' => $id))) {
                    print_r($data);
                    exit;
                    $cat_arr = array(
                        'name'             => $params['name'],
                        'contact'         => $params['phone'],
                        'address'         => $params['address'],
                        'reference'     => $params['reference'],
                        'date'             => $params['date'],
                        'description'     => $params['description'],
                        'follow_up_date' => $params['next_follow_date'],
                        'note'             => $params['note'],
                        'source'         => $params['source'],
                        'email'         => $params['email'],
                        'assigned'         => $params['assigned'],
                        'class'         => $params['class'],
                        'no_of_child'     => $params['num_child'],
                        'status'         => 'active',
                    );
                    //echo json_encode($cat_arr);exit;
                    if ($data = $this->Frontoffice_model->update_frontoffice('enquiry', $cat_arr, array('id' => $id))) {
                        http_response_code('200');
                        //$cat_ar['id']=$id;
                        $arr = array('Status' => "Success", 'data' => [$cat_arr], "msg" => "Addmission enquiry updated Successfully");
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                    }
                } else {
                    http_response_code('400');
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
    public function searchadmissionEnquiry()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $to_date = $this->input->get('to_date');
            $class = $this->input->get('class');
            $from_date = $this->input->get('from_date');
            $source = $this->input->get('source');
            $header = $this->input->request_headers();
            // echo $to_date;
            // echo $source;exit;
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Frontoffice_model->getTotalEnquiryRows($branchID, $to_date, $from_date, $source, $class);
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
                        if ($data = $this->Frontoffice_model->getEnquirytable($branchID, $to_date, $from_date, $source, $offset, $perPage, $class)) {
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


    public function admissionenqueryShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Frontoffice_model->frontofficeData('enquiry', $params['id'], $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Settings list");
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

    public function delete_enquiry($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $params   = json_decode(file_get_contents('php://input'), true);
                //$id = $params['id'];
                if ($this->Frontoffice_model->common_delete($id, 'enquiry')) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "msg" => "Data deleted Successfully");
                } else {
                    http_response_code('400');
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

    public function frontofficegetSource()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                //$params   = json_decode(file_get_contents('php://input'), true);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Frontoffice_model->getSourceFrontOffice($branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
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
    //-------------------------------------------VISITOR BOOK--------------------------------------------------//
    public function addvisitors()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['name']) || empty($params['purpose'])) {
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
                    $visitors = array(
                        'purpose' => $params['purpose'],
                        'name' => $params['name'],
                        'contact' => $params['phone'],
                        'id_proof' => $params['id_card'],
                        'no_of_pepple' => $params['number_of_person'],
                        'date' => $params['date'],
                        'in_time' => $params['in_time'],
                        'address' => $params['address'],
                        'note' => $params['note'],
                        'image' => $params['image'],
                        'fk_branchID' => $branchID,
                    );

                    if ($data = $this->Frontoffice_model->common_insert_frontoffice('visitors_book', $visitors)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $data, "msg" => "Visitor data added Successfully");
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
    public function editvisitorsdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            $id             = $params['id'];
            if (empty($params['name']) || empty($params['purpose'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $visitors = array(
                        'purpose' => $params['purpose'],
                        'name' => $params['name'],
                        'contact' => $params['phone'],
                        'id_proof' => $params['id_card'],
                        'no_of_pepple' => $params['number_of_person'],
                        'date' => $params['date'],
                        'in_time' => $params['in_time'],
                        'address' => $params['address'],
                        'out_time' => $params['out_time'],
                        'note' => $params['note'],
                        'image' => $params['image'],
                    );
                    if ($image = $this->Common_model->getimagebyID('image', 'visitors_book', array('id' => $id))) {
                        if ($image[0]['image'] != " " || $image[0]['image'] != null) {
                            if ($params['image'] != $image[0]['image']) {
                                $fileToDelete = 'uploads/branch/frontoffice/' . $image[0]['image'];
                                if (file_exists($fileToDelete)) {
                                    unlink($fileToDelete);
                                }
                            }
                        }
                    }

                    if ($data = $this->Frontoffice_model->update_frontoffice('visitors_book', $visitors, array('id' => $id))) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$visitors], "msg" => "Visitors data updated Successfully");
                    } else {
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

    public function deletevisitors($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            //$id = $params['id'];
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($image = $this->Common_model->getimagebyID('image', 'visitors_book', array('id' => $id))) {
                    if (!empty($image[0]['image'])) {
                        $fileToDelete = 'uploads/branch/frontoffice/' . $image[0]['image'];
                        if (file_exists($fileToDelete)) {
                            unlink($fileToDelete);
                        }
                    }
                }
                if ($data = $this->Frontoffice_model->common_delete($id, 'visitors_book')) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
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

    public function visitorbookShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Frontoffice_model->frontofficeData('visitors_book', $params['id'], $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "visitor book");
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

    public function visitortablelist()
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
                $totalRows = $this->Frontoffice_model->visitortablerowcount($branchID);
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
                        if ($data = $this->Frontoffice_model->fetchvisitortable($branchID, $offset, $perPage)) {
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
    //-------------------------------------------GENERAL CALLS------------------------------------//
    public function addgenaralcalls()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['phone'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $branchID = $jwtData['ID'];
                    } else {
                        $branchID = $jwtData['branchID'];
                    }
                    $calls = array(
                        'name' => $params['name'],
                        'contact' => $params['phone'],
                        'date' => $params['date'],
                        'description' => $params['description'],
                        'follow_up_date' => $params['follow_up_date'],
                        'call_dureation' => $params['call_dureation'],
                        'note' => $params['note'],
                        'call_type' => $params['call_type'],
                        'fk_branchID' => $branchID
                    );
                    //print_r($calls);exit;
                    if ($this->Frontoffice_model->common_insert_frontoffice('general_calls', $calls)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $calls, "msg" => "call log data added Successfully");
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

    public function editgenaralcall()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   =  $this->input->post();
            $header = $this->input->request_headers();
            $id             = $params['id'];
            if (empty($params['phone'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    $calls = array(
                        'name' => $params['name'],
                        'contact' => $params['phone'],
                        'date' => $params['date'],
                        'description' => $params['description'],
                        'follow_up_date' => $params['next_follow_up_date'],
                        'call_dureation' => $params['call_duration'],
                        'note' => $params['note'],
                        'call_type' => $params['call_type'],
                    );
                    if ($this->Frontoffice_model->update_frontoffice('general_calls', $calls, array('id' => $id))) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$calls], "msg" => "call log data updated Successfully");
                    } else {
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

    public function deletegeneralcalls($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Frontoffice_model->common_delete($id, 'general_calls')) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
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

    public function generalcallsShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Frontoffice_model->frontofficeData('general_calls', $params['id'], $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "visitor book");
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
    public function generalcalltablelist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $table = 'general_calls';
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
                $totalRows = $this->Frontoffice_model->getTotalRows($table, $branchID);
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
                        if ($data = $this->Frontoffice_model->fetchfrontofficetable($table, $branchID, $offset, $perPage)) {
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
    //----------------------------------------POSTAL DISPATCH--------------------------------------//
    public function addpostaldispatch()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    if ($auth === '') {
                        http_response_code('401');
                        echo json_encode(array("status" => false, "message" => "Authorization header missing"));
                        exit;
                    }
                    $jwtData = $this->objOfJwt->DecodeToken($auth);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                    } else {
                        $staffID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                        $branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
                    }
                    if ($branchID <= 0) {
                        http_response_code('400');
                        echo json_encode(array("status" => false, "message" => "invalid branch id"));
                        exit;
                    }
                    $reference = isset($params['refernce']) ? trim($params['refernce']) : '';
                    if (strlen($reference) > 255) {
                        $reference = substr($reference, 0, 255);
                    }
                    $title = isset($params['title']) ? trim($params['title']) : '';
                    if ($title === '') {
                        http_response_code('400');
                        echo json_encode(array("status" => false, "message" => "title required"));
                        exit;
                    }
                    if (strlen($title) > 255) {
                        $title = substr($title, 0, 255);
                    }
                    $from_title = isset($params['from_title']) ? trim($params['from_title']) : '';
                    if (strlen($from_title) > 255) {
                        $from_title = substr($from_title, 0, 255);
                    }
                    $address = isset($params['address']) ? trim($params['address']) : '';
                    if (strlen($address) > 2000) {
                        $address = substr($address, 0, 2000);
                    }
                    $note = isset($params['note']) ? trim($params['note']) : '';
                    if (strlen($note) > 2000) {
                        $note = substr($note, 0, 2000);
                    }
                    $date = isset($params['date']) ? trim($params['date']) : '';
                    if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                        http_response_code('400');
                        echo json_encode(array("status" => false, "message" => "invalid date format"));
                        exit;
                    }
                    $image = isset($params['image']) ? trim($params['image']) : '';
                    if (strlen($image) > 255) {
                        $image = substr($image, 0, 255);
                    }
                    $dispatch = array(
                        'reference_no' => $reference,
                        'to_title' => $title,
                        'address' => $address,
                        'note' => $note,
                        'from_title' => $from_title,
                        'date' => $date,
                        'type' => 'dispatch',
                        'image' => $image,
                        'fk_branchID' => $branchID
                    );

                    if ($data = $this->Frontoffice_model->common_insert_frontoffice('dispatch_receive', $dispatch)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$dispatch], "msg" => "Postal dispatch data added Successfully");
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

    public function editpostaldispatch()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            $id             = $params['id'];
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $dispatch = array(
                        'reference_no' => $params['refernce'],
                        'to_title' => $params['title'],
                        'address' => $params['address'],
                        'note' => $params['note'],
                        'from_title' => $params['from_title'],
                        'date' => $params['date'],
                        'type' => 'dispatch',
                        'image' => $params['image'],
                    );
                    if ($image = $this->Common_model->getimagebyID('image', 'dispatch_receive', array('id' => $id))) {
                        if ($image[0]['image'] != " " || $image[0]['image'] != null) {
                            if ($params['image'] != $image[0]['image']) {
                                $fileToDelete = 'uploads/branch/frontoffice/' . $image[0]['image'];
                                if (file_exists($fileToDelete)) {
                                    unlink($fileToDelete);
                                }
                            }
                        }
                    }
                    if ($this->Frontoffice_model->update_frontoffice('dispatch_receive', $dispatch, array('id' => $id))) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$dispatch], "msg" => "call log data updated Successfully");
                    } else {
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

    public function deletepostalreceivedispatch($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($image = $this->Common_model->getimagebyID('image', 'dispatch_receive', array('id' => $id))) {
                    if ($image[0]['image'] != " " || $image[0]['image'] != null) {
                        $fileToDelete = 'uploads/branch/frontoffice/' . $image[0]['image'];
                        if (file_exists($fileToDelete)) {
                            unlink($fileToDelete);
                        }
                    }
                }
                if ($data = $this->Frontoffice_model->common_delete($id, 'dispatch_receive')) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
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

    public function postaldispatchreceiveShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Frontoffice_model->frontofficeData('dispatch_receive', $params['id'], $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "visitor book");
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

    public function postaldispatchtablelist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $table = 'dispatch_receive';
            $type = "dispatch";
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
                $totalRows = $this->Frontoffice_model->getTotalRowsofrecivedispatch($table, $branchID, $type);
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
                        if ($data = $this->Frontoffice_model->fetchdispatchrecivetable($table, $branchID, $offset, $perPage, $type)) {
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => $data, 'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows));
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
    //-------------------------------------------POSTAL RECEIVE----------------------------------------------//
    public function addpostalrecive()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   =  $this->input->post();
            $header = $this->input->request_headers();
            $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    if ($auth === '') {
                        http_response_code('401');
                        echo json_encode(array("status" => false, "message" => "Authorization header missing"));
                        exit;
                    }
                    $jwtData = $this->objOfJwt->DecodeToken($auth);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                    } else {
                        $staffID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                        $branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
                    }
                    if ($branchID <= 0) {
                        http_response_code('400');
                        echo json_encode(array("status" => false, "message" => "invalid branch id"));
                        exit;
                    }
                    $reference = isset($params['refernce']) ? trim($params['refernce']) : '';
                    if (strlen($reference) > 255) {
                        $reference = substr($reference, 0, 255);
                    }
                    $title = isset($params['title']) ? trim($params['title']) : '';
                    if ($title === '') {
                        http_response_code('400');
                        echo json_encode(array("status" => false, "message" => "title required"));
                        exit;
                    }
                    if (strlen($title) > 255) {
                        $title = substr($title, 0, 255);
                    }
                    $from_title = isset($params['from_title']) ? trim($params['from_title']) : '';
                    if (strlen($from_title) > 255) {
                        $from_title = substr($from_title, 0, 255);
                    }
                    $address = isset($params['address']) ? trim($params['address']) : '';
                    if (strlen($address) > 2000) {
                        $address = substr($address, 0, 2000);
                    }
                    $note = isset($params['note']) ? trim($params['note']) : '';
                    if (strlen($note) > 2000) {
                        $note = substr($note, 0, 2000);
                    }
                    $date = isset($params['date']) ? trim($params['date']) : '';
                    if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                        http_response_code('400');
                        echo json_encode(array("status" => false, "message" => "invalid date format"));
                        exit;
                    }
                    $image = isset($params['image']) ? trim($params['image']) : '';
                    if (strlen($image) > 255) {
                        $image = substr($image, 0, 255);
                    }
                    $dispatch = array(
                        'reference_no' => $reference,
                        'to_title' => $title,
                        'address' => $address,
                        'note' => $note,
                        'from_title' => $from_title,
                        'date' => $date,
                        'type' => 'receive',
                        'image' => $image,
                        'fk_branchID' => $branchID
                    );
                    if ($data = $this->Frontoffice_model->common_insert_frontoffice('dispatch_receive', $dispatch)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $dispatch, "msg" => "postal recive added successfully");
                    } else {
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
    public function editpostalrecive()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   =  $this->input->post(); //json_decode(file_get_contents('php://input'), true);
            $id = $params['id'];
            $header = $this->input->request_headers();
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $dispatch = array(
                        'reference_no' => $params['refernce'],
                        'to_title' => $params['title'],
                        'address' => $params['address'],
                        'note' => $params['note'],
                        'from_title' => $params['from_title'],
                        'date' => $params['date'],
                        'type' => 'receive',
                        'image' => $params['image'],
                    );

                    if ($image = $this->Common_model->getimagebyID('image', 'dispatch_receive', array('id' => $id))) {
                        if ($image[0]['image'] != " " || $image[0]['image'] != null) {
                            if ($params['image'] != $image[0]['image']) {
                                $fileToDelete = 'uploads/branch/frontoffice/' . $image[0]['image'];
                                if (file_exists($fileToDelete)) {
                                    unlink($fileToDelete);
                                }
                            }
                        }
                    }
                    if ($data = $this->Frontoffice_model->update_frontoffice('dispatch_receive', $dispatch, array('id' => $params['id']))) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$dispatch], "msg" => "Postal receive data updated Successfully");
                    } else {
                        http_response_code('400');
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
    public function postalrecivetablelist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $table = 'dispatch_receive';
            $type = "receive";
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
                $totalRows = $this->Frontoffice_model->getTotalRowsofrecivedispatch($table, $branchID, $type);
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
                        if ($data = $this->Frontoffice_model->fetchdispatchrecivetable($table, $branchID, $offset, $perPage, $type)) {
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
    //-----------------------------------------COMPLAINT-----------------------------------------------------//
    public function addcomplaint()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            if (empty($params['complain_type']) || empty($params['complain_by_name'])) {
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
                    $complaint = array(
                        'complaint_type' => $params['complain_type'],
                        'name' => $params['complain_by_name'],
                        'contact' => $params['phone'],
                        'date' => $params['date'],
                        'description' => $params['description'],
                        'action_taken' => $params['action_token'],
                        'assigned' => $params['assigned'],
                        'note' => $params['note'],
                        'image' => $params['file'],
                        'fk_branchID' => $branchID
                    );
                    if ($data = $this->Frontoffice_model->common_insert_frontoffice('complaint', $complaint)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $data, "msg" => "complaint type found");
                    } else {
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
    public function editcomplaint()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            $id             = $params['id'];
            if (empty($params['complain_type']) || empty($params['complain_by_name'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $complaint = array(
                        'complaint_type' => $params['complain_type'],
                        'name' => $params['complain_by_name'],
                        'contact' => $params['phone'],
                        'date' => $params['date'],
                        'description' => $params['description'],
                        'action_taken' => $params['action_token'],
                        'assigned' => $params['assigned'],
                        'note' => $params['note'],
                        'image' => $params['file'],
                    );
                    if ($images = $this->Common_model->getimagebyID('image', 'complaint', array('id' => $id))) {
                        if ($images[0]['image'] != '') {
                            //echo 1111111; exit;
                            if ($params['file'] != $images[0]['image']) {
                                $fileToDelete = 'uploads/branch/frontoffice/' . $images[0]['image'];
                                if (file_exists($fileToDelete)) {
                                    unlink($fileToDelete);
                                }
                            }
                        }
                    }
                    if ($data = $this->Frontoffice_model->update_frontoffice('complaint', $complaint, array('id' => $id))) {
                        $arr = array('Status' => "Success", 'data' => [$complaint], "msg" => "call log data updated Successfully");
                    } else {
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
    public function complainttablelist()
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
                $totalRows = $this->Frontoffice_model->getTotalRows('complaint', $branchID);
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
                        if ($data = $this->Frontoffice_model->fetchcomplainttable($branchID, $offset, $perPage)) {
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
    public function complaintShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Frontoffice_model->frontofficeData('complaint', $params['id'], $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Settings list");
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

    public function deletecomplaint($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($image = $this->Common_model->getimagebyID('image', 'complaint', array('id' => $id))) {
                    if ($image[0]['image'] != " " || $image[0]['image'] != null) {
                        $fileToDelete = 'uploads/branch/frontoffice/' . $image[0]['image'];
                        if (file_exists($fileToDelete)) {
                            unlink($fileToDelete);
                        }
                    }
                }
                if ($this->Frontoffice_model->common_delete($id, 'complaint')) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "msg" => "Data deleted Successfully");
                } else {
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
    //-----------------------------------FRONT OFFICE SETUP--------------------------------------------//

    //_________________________________________SOURCE__________________________________________________//
    public function addsource()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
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
                    $complaint = array(
                        'source' => $params['name'],
                        'description' => $params['description'],
                        'fk_branchID' => $branchID
                    );
                    if ($data = $this->Frontoffice_model->common_insert_frontoffice('source', $complaint)) {
                        $arr = array('Status' => "Success", 'data' => $data, "msg" => "source added Successfully");
                    } else {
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
    public function editsource()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            $id = $params['id'];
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
                    $complaint = array(
                        'source' => $params['title'],
                        'description' => $params['description'],
                    );
                    if ($data = $this->Frontoffice_model->update_frontoffice('source', $complaint, array('id' => $id))) {
                        $arr = array('Status' => "Success", 'data' => [$complaint], "msg" => "source updated Successfully");
                    } else {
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
    public function deletesource($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Frontoffice_model->common_delete($id, 'source')) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        "msg" => "Data deleted Successfully"
                    );
                } else {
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

    public function sourceShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Frontoffice_model->frontofficeData('source', $params['id'], $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Settings list");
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

    public function sourcetablelist()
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
                $totalRows = $this->Frontoffice_model->getTotalRows('source', $branchID);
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
                        if ($data = $this->Frontoffice_model->fetchfrontofficetable('source', $branchID, $offset, $perPage)) {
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
    //____________________________________________COMPLAINT TYPE___________________________________________//

    public function addcomplaint_type()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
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

                    $complaint = array(
                        'complaint_type' => $params['name'],
                        'description' => $params['description'],
                        'fk_branchID' => $branchID
                    );
                    if ($data = $this->Frontoffice_model->common_insert_frontoffice('complaint_type', $complaint)) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            "msg" => "coplaint type added Successfully"
                        );
                    } else {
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
    public function editcomplaint_type()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            $id = $params['id'];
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

                    $complaint = array(
                        'complaint_type' => $params['title'],
                        'description' => $params['description'],
                    );
                    if ($data = $this->Frontoffice_model->update_frontoffice('complaint_type', $complaint, array('id' => $id))) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => [$complaint],
                            "msg" => "complaint type updated Successfully"
                        );
                    } else {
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
    }
    public function deletecomplaint_type($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            //$params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            //$id = $params['id'];
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Frontoffice_model->common_delete($id, 'complaint_type')) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        "msg" => "Data deleted Successfully"
                    );
                } else {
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
    public function complaint_typetablelist()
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
                $totalRows = $this->Frontoffice_model->getTotalRows('complaint_type', $branchID);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                        echo json_encode($arr);
                        exit;
                    } else {
                        $offset = ($page - 1) * $perPage;
                        $header = $this->input->request_headers();
                        if ($data = $this->Frontoffice_model->fetchfrontofficetable('complaint_type', $branchID, $offset, $perPage)) {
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

    public function complaintTypeShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Frontoffice_model->frontofficeData('complaint_type', $params['id'], $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Settings list");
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

    public function complainttypedropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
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
                if ($data = $this->Frontoffice_model->complaint_type($branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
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
    //________________________________________REFERENCE_______________________________________________//

    public function addreference()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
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
                    $complaint = array(
                        'reference' => $params['title'],
                        'description' => $params['description'],
                        'fk_branchID' => $branchID
                    );
                    if ($data = $this->Common_model->data_insert('reference', $complaint)) {
                        //$complaint['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $data, "msg" => "reference added Successfully");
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
    public function editreference()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            $id = $params['id'];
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
                    $complaint = array(
                        'reference' => $params['title'],
                        'description' => $params['description'],
                    );
                    if ($data = $this->Frontoffice_model->update_frontoffice('reference', $complaint, array('id' => $id))) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$complaint], "msg" => "reference updated Successfully");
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
    public function deletereference($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            //$params = $_POST;
            $header = $this->input->request_headers();
            //$id = $params['id'];
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Frontoffice_model->common_delete($id, 'reference')) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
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

    public function referencetablelist()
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
                $totalRows = $this->Frontoffice_model->getTotalRows('reference', $branchID);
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
                        if ($data = $this->Frontoffice_model->fetchfrontofficetable('reference', $branchID, $offset, $perPage)) {
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => $data, 'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows));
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

    public function referenceShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Frontoffice_model->frontofficeData('reference', $params['id'], $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Settings list");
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

    public function referencedropdown()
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
                if ($data = $this->Frontoffice_model->referencedropdown($branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    http_response_code('400');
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
    //______________________________________________VISITOR PURPOSE___________________________________________//
    public function addvisitors_purpose()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params = $this->input->post();
            //$params = $_POST;
            $header = $this->input->request_headers();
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
                    $complaint = array(
                        'visitors_purpose' => $params['name'],
                        'description' => $params['description'],
                        'fk_branchID' => $branchID
                    );
                    if ($data = $this->Frontoffice_model->common_insert_frontoffice('visitors_purpose', $complaint)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $complaint, "msg" => "visitors purpose added Successfully");
                    } else {
                        http_response_code('400');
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

    public function editvisitors_purpose()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
            $id_raw = isset($params['id']) ? $params['id'] : 0;
            $id = is_numeric($id_raw) ? intval($id_raw) : 0;
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    if ($auth === '') {
                        http_response_code('401');
                        echo json_encode(array("status" => false, "message" => "Authorization header missing"));
                        exit;
                    }
                    $jwtData = $this->objOfJwt->DecodeToken($auth);
                    $branchID = 0;
                    if ($jwtData['role'] == 'school') {
                        $branchID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                    } else {
                        $branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
                    }
                    if ($branchID <= 0 || $id <= 0) {
                        http_response_code('400');
                        echo json_encode(array("status" => false, "message" => "invalid branch or id"));
                        exit;
                    }
                    $title = isset($params['title']) ? trim($params['title']) : '';
                    if ($title === '') {
                        http_response_code('400');
                        echo json_encode(array("status" => false, "message" => "title required"));
                        exit;
                    }
                    if (strlen($title) > 255) {
                        $title = substr($title, 0, 255);
                    }
                    $description = isset($params['description']) ? trim($params['description']) : '';
                    if (strlen($description) > 2000) {
                        $description = substr($description, 0, 2000);
                    }
                    $complaint = array(
                        'visitors_purpose' => $title,
                        'description' => $description,
                    );
                    if ($data = $this->Frontoffice_model->update_frontoffice('visitors_purpose', $complaint, array('id' => $id, 'fk_branchID' => $branchID))) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => array('id' => $id), "msg" => "visitors purpose updated Successfully");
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
    public function deletevisitors_purpose($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            //$id = $params['id'];
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Frontoffice_model->common_delete($id, 'visitors_purpose')) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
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
    public function purposetablelist()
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
                $totalRows = $this->Frontoffice_model->getTotalRows('visitors_purpose', $branchID);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                        echo json_encode($arr);
                        exit;
                    } else {
                        $offset = ($page - 1) * $perPage;
                        $header = $this->input->request_headers();
                        if ($data = $this->Frontoffice_model->fetchfrontofficetable('visitors_purpose', $branchID, $offset, $perPage)) {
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

    public function visitorpurposeShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Frontoffice_model->frontofficeData('visitors_purpose', $params['id'], $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Settings list");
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

    public function purposedropdown()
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
                if ($data = $this->Frontoffice_model->purposedropdown($branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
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
    //__________________________________IF CARD___________________________________________________//
    public function addid_card()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            if (empty($params['name'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $branchID = $jwtData['ID'];
                    $complaint = array(
                        'id_name' => $params['name'],
                        'description' => $params['description'],
                        'fk_branchID' => $branchID
                    );
                    if ($data = $this->Frontoffice_model->common_insert_frontoffice('id_card', $complaint)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $data, "msg" => "Id card added Successfully");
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

    public function editid_card()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            $id = $params['id'];
            if (empty($params['name'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    $complaint = array(
                        'id_name' => $params['name'],
                        'description' => $params['description'],
                    );
                    if ($data = $this->Frontoffice_model->update_frontoffice('id_card', $complaint, array('id' => $id))) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $data, "msg" => "Id card updated Successfully");
                    } else {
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
    public function deleteid_card()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            $id = $params['id'];
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Frontoffice_model->common_delete($id, 'id_card')) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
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

    public function IDcarddropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['ID'];
                if ($data = $this->Frontoffice_model->fetchalldropdown('id_card', $branchID)) {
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

    public function uploadfrontofficeDocument()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {

            if ($_FILES['file']['name'] != '') {
                if (!is_dir('uploads/branch/frontoffice/')) {

                    mkdir('uploads/branch/frontoffice/', 0777);
                }
                $time = time();
                $config['upload_path'] = 'uploads/branch/frontoffice/';
                $config['file_name'] = $time . str_replace(' ', '_', $_FILES['file']['name']);
                $uploadfile = $config['file_name'];
                $config['allowed_types'] = 'gif|jpg|png|bmp|jpeg';
                $config['image_library'] = 'gd2';
                $config['overwrite'] = TRUE;
                $config['encrypt_name'] = FALSE;
                $config['remove_spaces'] = TRUE;
                $this->load->library('upload', $config);

                if (! is_dir($config['upload_path'])) die("THE UPLOAD DIRECTORY DOES NOT EXIST");
                if (! $this->upload->do_upload('file')) {
                    echo 'not move ..';
                    exit;
                } else {
                    $this->upload->initialize($config);
                    $source_image = realpath('uploads/branch/frontoffice/' . $uploadfile);
                    $config['image_library']   = 'gd2';
                    $config['source_image']    = $source_image;
                    $config['create_thumb']    = TRUE;
                    $config['maintain_ratio']  = FALSE;
                    $config['new_image']       =    'uploads/branch/frontoffice/' . $time . str_replace(' ', '_', $_FILES['file']['name']);;
                    $config['thumb_marker']    = '';
                    //$product_small_image=thumb_'.$time."_".$_FILES['small_image']['name'];
                }
                $arr = array('Status' => "Success", 'data' => $uploadfile, "msg" => "photo added successfully");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
            }
            echo json_encode($arr);
        }
    }

    public function getfrontpagedata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $date = date('Y-m-d');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Frontoffice_model->getTotalRowsoftable('enquiry', $branchID, $date);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                        echo json_encode($arr);
                        exit;
                    } else {
                        if ($data = $this->Frontoffice_model->currentdateEnquiry($branchID, $date)) {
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
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getfrontpagecallsdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $date = date('Y-m-d');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Frontoffice_model->getTotalRowsoftable('general_calls', $branchID, $date);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                        echo json_encode($arr);
                        exit;
                    } else {
                        if ($data = $this->Frontoffice_model->currentdatecalls($branchID, $date)) {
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
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
}
