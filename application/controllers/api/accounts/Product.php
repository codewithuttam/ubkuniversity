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
class Product extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Store_model');
        $this->load->model('Common_model');
        $this->load->model('Student_model');
        $this->load->model('Accounts_model');
        $this->load->helper('main_helper');
    }

    public function addproduct()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['name']) || empty($params['vendor_id']) || empty($params['fk_categoryID']) || empty($params['price']) || empty($params['hsn_code'])) {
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
                    $insert_array = array(
                        'name' => $params['name'],
                        'fk_categoryID' => $params['fk_categoryID'],
                        'fk_vendor_id' => $params['vendor_id'],
                        'fk_sub_categoryID' => $params['fk_sub_categoryID'],
                        'quantity' => $params['quantity'],
                        'hsn_code' => $params['hsn_code'],
                        'description' => $params['description'],
                        'image' => $params['image'],
                        'fk_branchID' => $branchID,
                        'price' => $params['price'],
                        'unitID' => $params['unit'],
                        'barcode' => $barcode
                    );

                    if ($data = $this->Store_model->addproduct($insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $insert_array, "msg" => "Product added Successfully");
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

    public function editproduct()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['name']) || empty($params['fk_vendor_id']) || empty($params['fk_categoryID']) || empty($params['price']) || empty($params['hsn_code'])) {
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
                    $set_array = array(
                        'name' => $params['name'],
                        'fk_vendor_id' => $params['fk_vendor_id'],
                        'fk_categoryID' => $params['fk_categoryID'],
                        'fk_sub_categoryID' => $params['fk_sub_categoryID'],
                        'hsn_code' => $params['hsn_code'],
                        'description' => $params['description'],
                        'image' => $params['image'],
                        'price' => $params['price'],
                        'fk_branchID' => $branchID,
                        'unitID' => $params['unit'],
                        'barcode' => $barcode
                    );
                    if ($image = $this->Common_model->getimagebyID('image', 'product', array('id' => $params['id']))) {
                        if ($image[0]['image'] != " " || $image[0]['image'] != null) {
                            if ($params['image'] != $image[0]['image']) {
                                $fileToDelete = 'uploads/branch/frontoffice/' . $image[0]['image'];
                                if (file_exists($fileToDelete)) {
                                    unlink($fileToDelete);
                                }
                            }
                        }
                    }
                    if ($this->Common_model->data_update('product', $set_array, array('id' => $params['id']))) {
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $insert_array, "msg" => "Product type updated Successfully");
                    } else {
                        http_response_code('200');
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

    public function removeproduct($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                 $this->objOfJwt->DecodeToken($header['Authorization']);
                 if ($image = $this->Common_model->getimagebyID('image', 'product', array('id' => $id))) {
                    if ($image[0]['image'] != " " || $image[0]['image'] != null) {
                        $fileToDelete = 'uploads/branch/frontoffice/' . $image[0]['image'];
                        if (file_exists($fileToDelete)) {
                            unlink($fileToDelete);
                        }
                    }
                }
                if ($data = $this->Common_model->data_remove('product', array('id' => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Product removed Successfully");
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

    public function productdropdown()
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
                if ($data = $this->Common_model->getproductdropdownwithdata('product', $branchID, 'id', 'name')) {
                    http_response_code('200');
                    $arr = $data;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function productdropdownAccounts()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $type = $this->input->get('type');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Accounts_model->getproductdropdownwithdataAccounts('product', $branchID, 'id', 'name', $type)) {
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
                echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getproductbyid()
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
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->showalldata('product', $id, $branchID)) {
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
                echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function fetchproducttable()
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
                $totalRows = $this->Common_model->getTotalRows("product", $branchID);
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    $totalPages = ceil($totalRows / $perPage);
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                    } else {
                        $offset = ($page - 1) * $perPage;
                        $header = $this->input->request_headers();

                        if ($data = $this->Store_model->fetchProductTable($branchID, $offset, $perPage)) {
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
                echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function searchproductbyNameandBarcode()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $name   = $this->input->get('name');
            $barcode   = $this->input->get('barcode');
            $vendorID   = $this->input->get('vendor_id');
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
                if ($data = $this->Store_model->fetchproduct($branchID, $name, $barcode, $vendorID)) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                    );
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function sellproduct()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $postData = $params['arg'];
            $product_data = json_decode($postData['product'], true);
            $header = $this->input->request_headers();
            $payment_type = $postData['payment_type'];
            $student_id = $postData['student_id'];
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
                $academy_session_id = $jwtData['active_session'];
                if (empty($payment_type) || empty($student_id) || empty($academy_session_id)) {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => REQUIRED_FIELD
                    );
                    echo json_encode($arr);
                    exit;
                } else {
                    $payment_reciept = array(
                        'receipt_no' => receiptNumber($branchID),
                        'Fees_info' => 'Store Product',
                        'fees_discount' => $postData['discount'],
                        'receipt_amount' => $postData['amount'] - $postData['discount'],
                        'total_payable_amount' => $postData['total_payable_amount'],
                        'receipt_date' => date('Y-m-d'),
                        'fee_receipt' => $postData['attchement'],
                        'fk_student_id' => $student_id,
                        'fk_branchID' => $branchID,
                        'receipt_type' => 'store_payment',
                        'payment_mode' => $postData['payment_type'],
                        'recived_by' => $staffID,
                        'role_type' => $role_type,
                        'payment_status' => 'paid',
                        'academy_session_id' => $academy_session_id,
                        'fk_emi_id' => 0
                    );
                    if ($fees_recipt_id = $this->Store_model->sell_product($student_id, $payment_reciept, $product_data)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $fees_recipt_id);
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "failed", 'message' => '!ohh someting went Wrong please try Again');
                    }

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

    public function purchaseProduct()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $this->input->post();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($params != null) {
                    $vendorID = $params['vendor_id'];
                    foreach ($params['product'] as $value) {
                        $producID = $value['product_id'];
                        $quantity = $value['quantity'];
                        $price = $value['price'];
                        if ($data = $this->Store_model->productDetails($branchID, $producID)) {
                            $availquantity = $data[0]['quantity'];
                            $totalPrice = $price * $quantity;
                            $productdetails = array(
                                'fk_product_id' => $producID,
                                'fk_branchID' => $branchID,
                                'perunit_price' => $price,
                                'quantity' => $quantity,
                                'vendor_id' => $vendorID,
                                'total_price' => $totalPrice,
                                'date' => date('Y-m-d'),
                            );
                            if ($this->Common_model->data_insert('purchase_product', $productdetails)) {
                                $remainQuantity = $availquantity + $quantity;
                                $updatedetails = array(
                                    'quantity' => $remainQuantity,
                                    'buying_price' => $price
                                );
                                if ($data = $this->Common_model->data_update('product', $updatedetails, array('id' => $producID, 'fk_branchID' => $branchID))) {
                                    http_response_code(200);
                                    $arr = array('Status' => "Success", 'data' => $data, 'msg' => "Successfull");
                                } else {
                                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => "something is wrong");
                                }
                            } else {
                                $arr = array('Status' => "Failed", 'data' => [], 'msg' => "something is wrong");
                            }
                        } else {
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No product found.");
                        }
                    }
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => PLEASE_TRY_AGAIN);
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }
    public function searchVendorbyName()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $key = $this->input->get('id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($key != '') {
                    if ($data = $this->Store_model->getvendorbyNameBarcode($branchID, $key)) {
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
    public function getstoreSellReports()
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
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }


                $academy_session_id = $this->input->get("session_id");
                $class = $this->input->get("class");
                $section = $this->input->get("section");
                $student_id = $this->input->get("student_id");
                $duration = $this->input->get("duration");
                $getstudentSelling = $this->Store_model->getstudentstoreRecipt($academy_session_id, $branchID, $class, $section, $student_id, $duration);
                foreach ($getstudentSelling as $key => $val) {
                    $product_report = $this->Store_model->getstudentSelling($academy_session_id, $branchID, $val['receipt_id']);
                    $getstudentSelling[$key]['product_details'] = $product_report;
                }
                http_response_code('200');
                $arr = array('Status' => "Success", "data" => $getstudentSelling);
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function addStock()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }

                $stackData = array(
                    'product_id' => $this->input->post('product_id'),
                    'qty' => $this->input->post('qty'),
                    'type' => 'IN',
                    'tran_date' => $this->input->post('tran_date'),
                    'remarks' => $this->input->post('remarks'),
                    'reference_no' => $this->input->post('reference_no'),
                );
                if ($this->Store_model->addStock($stackData, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "data" => $stackData);
                    echo json_encode($arr);
                } else {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => "Failed to add stock."));
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
}
