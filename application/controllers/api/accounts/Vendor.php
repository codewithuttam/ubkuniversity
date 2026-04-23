<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
require_once APPPATH .'/libraries/CreatorJwt.php';
class Vendor extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Store_model');
        $this->load->model('Common_model');
        $this->load->helper('main_helper');
    }

    public function addvendor()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['name'])  || empty($params['phone'])|| empty($params['business_name'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $branchID = $jwtData['ID'];
                    }else{
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'name' => $params['name'],
                        'email' => $params['email'],
                        'vendor_img' => $params['image'],
                        'business_name' => $params['business_name'],
                        'address' => $params['address'],
                        'gst' => $params['gst_number'],
                        'cin_number' => $params['cin_num'],
                        'phone' => $params['phone'],
                        'ifsc_code' => $params['ifsc_code'],
                        'acc_holder_name' => $params['acc_holder_name'],
                        'acc_number' => $params['acc_number'],
                        'fk_branchID' => $branchID,
                        'upi_id' => $params['upi_id'],
                        'vendor_status' => 'active'
                    );
                    if ($data = $this->Common_model->data_insert('vendor', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $insert_array, "msg" => PRODUCT_ADDED_SUCCESSFULL);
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

    public function editVendor()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['name'])  || empty($params['email']) || empty($params['phone'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    $set_array = array(
                        'name' => $params['name'],
                        'email' => $params['email'],
                        'vendor_img' => $params['image'],
                        'business_name' => $params['business_name'],
                        'address' => $params['address'],
                        'gst' => $params['gst_number'],
                        'cin_number' => $params['cin_num'],
                        'phone' => $params['phone'],
                        'ifsc_code' => $params['ifsc_code'],
                        'acc_holder_name' => $params['acc_holder_name'],
                        'acc_number' => $params['acc_number'],
                        'upi_id' => $params['upi_id'],
                    );
                    if($image = $this->Common_model->getimagebyID('vendor_img','vendor',array('id'=>$params['id']))){
                        $vendor_img = trim((string) $image[0]['vendor_img']);
                        if ($vendor_img !== '' && $params['image'] != $vendor_img) {
                            $fileToDelete = 'uploads/branch/frontoffice/' . $vendor_img;
                            if (file_exists($fileToDelete)) {
                                unlink($fileToDelete);
                            }
                        }
                    }
                    if ($this->Common_model->data_update('vendor', $set_array, array('id' => $params['id']))) {
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$set_array], "msg" =>PRODUCT_ADDED_SUCCESSFULL);
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$set_array], "msg" => PLEASE_TRY_AGAIN);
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

    public function removecategory($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('vendor', array('id' => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Category removed Successfully");
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
    
            echo json_encode($arr);
        }
    }

    public function vendorlist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($jwtData['role'] == 'school')
                {
                    $branchID = $jwtData['ID'];
                }else{
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->getdropdown('vendor', $branchID,'id','name')) {
                    $arr = $data;
                } else {
                    $arr = array();
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function vendordetailsbyid()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($jwtData['role'] == 'school')
                {
                    $branchID = $jwtData['ID'];
                }else{
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->showalldata('vendor', $id, $branchID)) {
                    http_response_code('200');
                    echo json_encode($data);exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' =>NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function vendorTable()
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
                if($jwtData['role'] == 'school')
                {
                    $branchID = $jwtData['ID'];
                }else{
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Common_model->getTotalRows("vendor", $branchID);
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if($totalRows > $perPage ){
                        $totalPages = ceil($totalRows / $perPage);
                    }else{
                        $totalPages =1;
                    }
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                    } else {
                        $offset = ($page - 1) * $perPage;
                        $header = $this->input->request_headers();

                        if ($data = $this->Common_model->fetchfrontofficetable('vendor', $branchID, $offset, $perPage)) {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
                        }
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
                exit;
            }
            echo json_encode($arr);
        }
    }
}
