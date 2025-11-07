<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
use phpDocumentor\Reflection\Types\Integer;
require APPPATH . '/libraries/CreatorJwt.php';
class Purchase_entry extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Accounts_model');
        $this->load->model('Common_model');
        $this->load->helper('main_helper');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    }

    //purchase entries new

    public function addPurchaseEntryNew()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $params   = $this->input->post();
            // $params = json_decode(file_get_contents('php://input'), true);
            //print_r($params);exit;

            if (empty($params['invoice_no']) || empty($params['fk_partyAC_id']) || empty($params['fk_purchase_ledger_id']) || empty($params['amount']) || empty($params['date']) || empty($params['netamount']) || empty($params['products'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "Please Enter all required field");
                echo json_encode($arr);
                exit;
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
                    $insert_array = array(
                        'fk_companyID' => $params['fk_companyID'],
                        'fk_partyAC_id' => $params['fk_partyAC_id'],
                        'fk_purchase_ledger_id' => $params['fk_purchase_ledger_id'],
                        'invoice_no' => $params['invoice_no'],
                        'Provide_Receipt_Details' => $params['Provide_Receipt_Details'],
                        'receipt_details' => (isset($params['receipt_details']) && !empty($params['receipt_details'])) ? json_encode($params['receipt_details']) : '',
                        'amount' => $params['amount'],
                        'netamount' => $params['netamount'],
                        'tax_details' => (isset($params['tax']) && !empty($params['tax'])) ? json_encode($params['tax']) : '',
                        'tax_amount' => $params['tax_amount'],
                        'fk_roundOff_ledger_id' => isset($params['fk_roundOff_ledger_id']) ? $params['fk_roundOff_ledger_id'] : 0,
                        'round_off_amount' => $params['round_off_amount'],
                        // 'discount' => $params['discount'],
                        // 'disc_af_tax' => $params['disc_af_tax'],
                        'notes' => $params['notes'],
                        'receipt_date' => $params['date'],
                    );
                    // print_r($insert_array);exit;
                    if ($data = $this->Common_model->data_insert('purchase_voucher', $insert_array)) {
                        $insert_array['id'] = $data;

                        $products = ($params['products']);
                        foreach ($products as $i => $product) {
                            $insert = array(
                                'fk_purchaseID' =>  $data,
                                'fk_product_id' =>  $products[$i]['fk_productID'],
                                'qty' =>  $products[$i]['qty'],
                                'unit_name' => $products[$i]['unit_name'],
                                'fk_unitID' =>  $products[$i]['unitID'],
                                'rate' =>  $products[$i]['rate'],
                                'total' =>  $products[$i]['total'],
                            );
                            if ($this->Accounts_model->productqtyupdate('product', 'quantity', '+' . $products[$i]['qty'], array('id' => $products[$i]['fk_productID']))) {
                                $this->Common_model->data_insert('purchase_voucher_invoice', $insert);
                            } else {
                                $this->Common_model->data_remove('purchase_voucher', array("id" => $data));
                                http_response_code('500');
                                $arr = array('Status' => "Failed", 'data' => [$insert], "msg" => "Error Entering into Purchase");
                                echo json_encode($arr);
                                exit;
                            }
                        }
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Purchase Entry added Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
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

    public function getMonthlyPurchaseRecord()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $id = $this->input->get('company_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($company = $this->Accounts_model->getdatabyID('company_accounts', array('id' => $id))) {
                    $fy_start = $company[0]['fy_start'];
                    $fy_end = $company[0]['fy_end'];

                    $currentDate = new DateTime($fy_start);
                    $finalDate = new DateTime($fy_end);
                    $endDates = [];

                    while ($currentDate <= $finalDate) {
                        $endOfMonth = $currentDate->format('Y-m-t');
                        if (date('Y-m-d', strtotime($endOfMonth)) > date('Y-m-d', strtotime($fy_end))) {
                            $endDates = date('Y-m-d', strtotime($fy_end));
                        } else {
                            $endDates = $endOfMonth;
                        }
                        $purchase_records = $this->Accounts_model->getTransactionRecordMonthly('purchase_voucher', array('fk_companyID' => $id, 'receipt_date >=' => $currentDate->format('Y-m-d'), 'receipt_date <=' => $endDates), 'COALESCE(SUM(netamount), 0) AS total_netamount');

                        if (number_format($purchase_records[0]['total_netamount'], 2) != 0) {
                            $data['end_date'] = $endDates;
                        }

                        $data['data'][] = array(
                            'date' => $endDates,
                            'amount' => number_format($purchase_records[0]['total_netamount'], 2),
                            'month_name' => date('F', strtotime($endDates))
                        );

                        $currentDate->modify('first day of next month');
                    }
                    $data['fy_start'] = $fy_start;
                    $data['fy_end'] = $fy_end;

                    http_response_code('200');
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

    public function getPurhcaseRecordsByMonth()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            $month_end = $this->input->get('month_end');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $date = new DateTime($month_end);
                $month_start = $date->modify('first day of this month')->format('Y-m-d');

                if ($purchase_records = $this->Accounts_model->getTransactionDetailsByMonth('purchase_voucher', array('purchase_voucher.fk_companyID' => $company_id, 'receipt_date >=' => $month_start, 'receipt_date <=' => $month_end), 'purchase_voucher.*, l.name')) {
                    http_response_code('200');
                    //$arr = array('Status' => "Success",'data' => $,"msg" => "visitor book");
                    echo json_encode($purchase_records);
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

    public function getInvoiceDataByPurchaseVoucher()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $id = $this->input->get('id');
            $company_id = $this->input->get('company_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data['purchase_table'] = $this->Accounts_model->getdatabyID('purchase_voucher', array('id' => $id, 'fk_companyID' => $company_id))) {

                    $data['products_details'] = $this->Accounts_model->getProductDetailsByTransactionId('purchase_voucher_invoice', 'purchase_voucher_invoice.*,product.*', array('purchase_voucher_invoice.fk_purchaseID' => $id));
                    $data['company_data'] = $this->Accounts_model->getLedgerDetailsByLedgerId('company_accounts', array('company_accounts.id' => $company_id));
                    $data['ledger_data'] = $this->Accounts_model->getLedgerDetailsByLedgerId('ledger', array('ledger.id' => $data['purchase_table'][0]['fk_partyAC_id']));

                    http_response_code('200');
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

    // Purchase Entries functionalities

    public function addpurchaseentry()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $params   = $this->input->post();
            // $params = json_decode(file_get_contents('php://input'), true);
            //print_r($params);exit;

            if (empty($params['fk_ledgerID']) || empty($params['bill_no']) || empty($params['products']) || empty($params['amount']) || empty($params['date']) || empty($params['total_amount'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "Please Enter all required field");
                echo json_encode($arr);
                exit;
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
                    $insert_array = array(
                        'fk_companyID' => $params['fk_companyID'],
                        'fk_ledgerID' => $params['fk_ledgerID'],
                        // 'fk_productID' => $params['fk_productID'],
                        'bill_no' => $params['bill_no'],
                        // 'qty' => $params['qty'],
                        // 'unitID' => $params['unitID'],
                        // 'rate' => $params['rate'],
                        'invoice_no' => $params['invoice_no'],
                        'amount' => $params['amount'],
                        'tax' => number_format($params['tax'], 2),
                        'discount' => $params['discount'],
                        'disc_af_tax' => $params['disc_af_tax'],
                        'service_charge' => $params['service_charge'],
                        'total_amount' => number_format($params['total_amount'], 2),
                        'notes' => $params['notes'],
                        'date' => $params['date'],
                        'tax_type' => $params['tax_type'],
                        'payment_mode' => $params['payment_mode'],
                        'dispatch_doc_no' => $params['dispatch_doc_no'],
                        'dispatch_thru' => $params['dispatch_thru'],
                        'destination' => $params['destination'],
                        'reference_no' => $params['reference_no'],
                    );
                    // print_r($insert_array);exit;
                    if ($data = $this->Common_model->data_insert('purchase_entries', $insert_array)) {
                        $insert_array['id'] = $data;

                        $products = ($params['products']);
                        foreach ($products as $i => $product) {
                            $insert = array(
                                'fk_purchaseID' =>  $data,
                                'fk_productID' =>  $products[$i]['fk_productID'],
                                'qty' =>  $products[$i]['qty'],
                                'rate' =>  $products[$i]['rate'],
                                'total' =>  $products[$i]['total'],
                                'unitID' =>  $products[$i]['unitID'],
                            );
                            if ($this->Accounts_model->productqtyupdate('product', 'quantity', '+' . $products[$i]['qty'], array('id' => $products[$i]['fk_productID']))) {
                                $this->Common_model->data_insert('purchase_invoice', $insert);
                            } else {
                                http_response_code('500');
                                $arr = array('Status' => "Failed", 'data' => [$insert], "msg" => "Error Entering into Purchase");
                                echo json_encode($arr);
                                exit;
                            }
                        }
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Purchase Entry added Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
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

    public function editpurchaseentry()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            // $params = json_decode(file_get_contents('php://input'), true);
            if (empty($params['fk_ledgerID'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "Please enter all required field");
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
                        'fk_companyID' => $params['fk_companyID'],
                        'fk_ledgerID' => $params['fk_ledgerID'],
                        // 'fk_productID' => $params['fk_productID'],
                        'bill_no' => $params['bill_no'],
                        // 'qty' => $params['qty'],
                        // 'unitID' => $params['unitID'],
                        // 'rate' => $params['rate'],
                        'invoice_no' => $params['invoice_no'],
                        'amount' => $params['amount'],
                        'tax' => number_format($params['tax'], 2),
                        'discount' => $params['discount'],
                        'disc_af_tax' => $params['disc_af_tax'],
                        'service_charge' => $params['service_charge'],
                        'total_amount' => number_format($params['total_amount'], 2),
                        'notes' => $params['notes'],
                        'date' => $params['date'],
                        'tax_type' => $params['tax_type'],
                        'payment_mode' => $params['payment_mode'],
                        'dispatch_doc_no' => $params['dispatch_doc_no'],
                        'dispatch_thru' => $params['dispatch_thru'],
                        'destination' => $params['destination'],
                        'reference_no' => $params['reference_no'],
                    );
                    if ($data = $this->Common_model->data_update('purchase_entries', $insert_array, array('id' => $params['id'])) && $delete = $this->Common_model->data_remove('purchase_invoice', array('fk_purchaseID' => $params['id']))) {

                        $products = $params['products'];
                        foreach ($products as $i => $product) {
                            $insert = array(
                                'fk_purchaseID' =>  $data,
                                'fk_productID' =>  $products[$i]['fk_productID'],
                                'qty' =>  $products[$i]['qty'],
                                'rate' =>  $products[$i]['rate'],
                                'total' =>  $products[$i]['total'],
                                'unitID' =>  $products[$i]['unitID'],
                            );
                            $this->Common_model->data_insert('purchase_invoice', $insert);
                        }

                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Group updated Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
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

    public function getpurchasedatabyid()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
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
                if ($data = $this->Accounts_model->getdatabyID('purchase_entries', array('id' => $id))) {

                    if ($data[0]['tax_type'] == 'gst') {
                        $data['transaction_terms'] = $this->Accounts_model->gettaxdata($data[0]['fk_companyID'], 'purchase', 'yes');
                        $data['transaction_terms']['tax_type'] = 'GST';
                    } else if ($data[0]['tax_type'] == 'igst') {
                        $data['transaction_terms'] = $this->Accounts_model->gettaxdata($data[0]['fk_companyID'], 'purchase', 'no');
                        $data['transaction_terms']['tax_type'] = 'IGST';
                    }

                    $check_data = $this->Accounts_model->checkTaxType($data[0]['fk_companyID'], $data[0]['fk_ledgerID']);
                    $data['ledger_details'] = [
                        'ledger_pan' => $check_data[0]['pan_no'],
                        'opening_ledger_type' => $check_data[0]['type'],
                        'opening_ledger_amount' => $check_data[0]['amount'],
                        'is_gst' => 'no',
                        'tax_type' => 'other'
                    ];

                    $products = $this->Accounts_model->getdatabyID('purchase_invoice', array('fk_purchaseID' => $id));
                    foreach ($products as &$p) {
                        $unit_name = $this->Accounts_model->getdataIDbyID($p['unitID'], 'unit', 'name');
                        $p['unit_name'] = $unit_name[0]['name'];
                    }
                    $data['products'] = $products;
                    http_response_code('200');
                    //$arr = array('Status' => "Success",'data' => $,"msg" => "visitor book");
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

    public function deletepurchase($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('purchase_entries', array("id" => $id)) && $delete = $this->Common_model->data_remove('purchase_invoice', array('fk_purchaseID' => $id))) {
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


    public function purchasetable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Accounts_model->getTotalRows("purchase_entries", $company_id);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => "Invalid page number.");
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($data = $this->Accounts_model->fetchfrontofficetable('purchase_entries', $company_id, $offset, $perPage)) {

                            foreach ($data as &$entry) {
                                $ledger_detail = $this->Accounts_model->getdataIDbyID($entry['fk_ledgerID'], 'ledger_accounts', 'ac_name,pan_no,tax_number');
                                $entry['ledger_ac_name'] = $ledger_detail[0]['ac_name'];
                                $entry['ledger_pan'] = $ledger_detail[0]['pan_no'];
                                $entry['ledger_tax'] = $ledger_detail[0]['tax_number'];
                            }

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

    public function invoicedatabypurchaseID()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $purchase_id = $this->input->get('id');
            $company_id = $this->input->get('company_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }

                if ($products = $this->Accounts_model->getproductsdetailsbytransactionID('purchase_invoice pi', array('pi.fk_purchaseID' => $purchase_id))) {

                    $ledger_data = $this->Accounts_model->getledgerdetailsbytransactionID('purchase_entries pe', array('pe.id' => $purchase_id));

                    $company_data = $this->Accounts_model->getcompanydetailsbyledgerID('company_accounts ca', array('la.id' => $ledger_data[0]['fk_ledgerID']));

                    $purchase_table_data = $this->Accounts_model->getdataIDbyID($purchase_id, 'purchase_entries', '*');
                    $tax_type = $purchase_table_data[0]['tax_type'];

                    if ($tax_type == 'gst') {
                        $transaction_terms = $this->Accounts_model->gettaxdata($company_id, 'purchase', 'yes');
                    } else if ($tax_type == 'igst') {
                        $transaction_terms = $this->Accounts_model->gettaxdata($company_id, 'purchase', 'no');
                    } else {
                        $transaction_terms = $this->Common_model->getdatabyID('transaction_terms', array('fk_companyID' => $company_id, 'type' => 'purchase'));
                    }

                    $data = [
                        'products' => $products,
                        'ledger_data' => $ledger_data,
                        'company_data' => $company_data,
                        'transaction_terms' => $transaction_terms,
                        'purchase_table_data' => $purchase_table_data,
                    ];

                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [$data], "msg" => "Invoice Data Fetched Successfully!");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getPurchaseInvoiceNumber()
    {
        //$main_helper = new Main_helper();
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                    if ($admission_number = getnew_invoice_Number($company_id, 'purchase')) {
                        $arr = array('Status' => "Success", 'data' => $admission_number, "msg" => "Here is the new admission number");
                        echo json_encode($arr, JSON_UNESCAPED_SLASHES);
                        exit;
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "You have to set Company Initial Name first!!");
                    }
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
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
