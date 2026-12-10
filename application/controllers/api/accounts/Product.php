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
class Product extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('StoreModel');
        $this->load->model('CommonModel');
        $this->load->model('StudentModel');
        $this->load->model('AccountsModel');
        $this->load->model('Account_model');
        $this->load->library('AccountingService');
        $this->load->helper('main_helper');
    }

    public function addproduct()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $params   = $this->getJsonBody();
            if (empty($params['name']) || empty($params['vendor_id']) || empty($params['fk_categoryID']) ) {
                echo json_encode(array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD));
                die;
            }
            $barcode = $params['barcode'];
            if ($params['barcode'] == '') {
                $barcode = generateBarcode();
            }
            $insert_array = array(
                'name' => $params['name'],
                'fk_categoryID' => $params['fk_categoryID'],
                'fk_vendor_id' => $params['vendor_id'],
                'fk_sub_categoryID' => $params['fk_sub_categoryID'],
                'quantity' => $params['quantity'],
                'hsn_code' => $params['hsn_code'],
                'description' => $params['description'],
                'image' => @$params['image'],
                'fk_branchID' => $branchID,
                'price' => $params['price'],
                'unitID' => $params['unit'],
                'barcode' => $barcode
            );
            $insert_array = array_merge($insert_array, $this->stockIssueFields($params));
            // University stores (M10): once live, stock comes in only through goods receipts.
            require_once APPPATH . 'helpers/university_usage_helper.php';
            if ((int) ($params['quantity'] ?? 0) !== 0 && university_stores_live($this->db, (int) $branchID)) {
                $this->response(409, 'University stores are live: add the item with quantity 0; stock comes in through goods receipts (GRN).');
                return;
            }

            if ($data = $this->StoreModel->addproduct($insert_array)) {
                $insert_array['id'] = $data;
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $insert_array, "msg" => "Product added Successfully");
            } else {
                http_response_code('400');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function editproduct()
    {
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $params   = $this->getJsonBody();
            if (empty($params['name']) || empty($params['fk_vendor_id']) || empty($params['fk_categoryID']) ) {
                echo json_encode(array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD));
                die;
            }
            $barcode = $params['barcode'];
            if ($params['barcode'] == '') {
                $barcode = generateBarcode();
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
            $set_array = array_merge($set_array, $this->stockIssueFields($params));
            if (
                ($image = $this->CommonModel->getimagebyID('image', 'product', array('id' => $params['id'])))
                && $image[0]['image'] != " "
                && $image[0]['image'] != null
                && $params['image'] != $image[0]['image']
            ) {
                $fileToDelete = 'uploads/branch/frontoffice/' . $image[0]['image'];
                if (file_exists($fileToDelete)) {
                    unlink($fileToDelete);
                }
            }
            if ($this->CommonModel->data_update('product', $set_array, array('id' => $params['id']))) {
                $this->response(200, "Product type updated Successfully", [$set_array]);
            } else {
                $this->response(400, "Product type updated Failed", []);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
            return;
        }
    }

    public function removeproduct(int $id)
    {
        $this->validateRequest('DELETE');
        $header = $this->input->request_headers();
        try {
            $this->objOfJwt->DecodeToken($header['Authorization']);
            // Items on university requisitions or purchase orders are kept (M8a).
            require_once APPPATH . 'helpers/university_usage_helper.php';
            if (university_uses_product($this->db, $id)) {
                $this->response(409, 'This item is used on university requisitions, purchase orders or in the university stores and cannot be deleted.');
                return;
            }
            if (
                ($image = $this->CommonModel->getimagebyID('image', 'product', array('id' => $id)))
                && $image[0]['image'] != " "
                && $image[0]['image'] != null
            ) {
                $fileToDelete = 'uploads/branch/frontoffice/' . $image[0]['image'];
                if (file_exists($fileToDelete)) {
                    unlink($fileToDelete);
                }
            }
            if ($data = $this->CommonModel->data_remove('product', array('id' => $id))) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data, "msg" => "Product removed Successfully");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
            return;
        }
        echo json_encode($arr);
    }

    public function productdropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];

            if ($data = $this->CommonModel->getproductdropdownwithdata('product', $branchID, 'id', 'name')) {
                http_response_code('200');
                $arr = $data;
            } else {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
        echo json_encode($arr);
    }

    public function productdropdownAccounts()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $type = $this->input->get('type');
            if ($data = $this->AccountsModel->getproductdropdownwithdataAccounts('product', $branchID, 'id', 'name', $type)) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                );
            } else {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function getproductbyid()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $id   = $this->input->get('id');
            if ($data = $this->CommonModel->showalldata('product', $id, $branchID)) {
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
            $this->response(401, $e->getMessage());
        }
        echo json_encode($arr);
    }

    public function fetchproducttable()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $totalRows = $this->CommonModel->getTotalRows("product", $branchID);
            if ($totalRows == 0) {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            } else {
                $totalPages = ceil($totalRows / $perPage);
                if ($page <= 0 || $page > $totalPages) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                } else {
                    $offset = ($page - 1) * $perPage;
                    if ($data = $this->StoreModel->fetchProductTable($branchID, $offset, $perPage)) {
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

    public function searchproductbyNameandBarcode()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $name   = $this->input->get('name');
            $barcode   = $this->input->get('barcode');
            $vendorID   = $this->input->get('vendor_id');
            if ($data = $this->StoreModel->fetchproduct($branchID, $name, $barcode, $vendorID)) {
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
            $this->response(401, $e->getMessage());
        }
        echo json_encode($arr);
    }

    public function sellproduct()
    {
        $this->validateRequest('POST');
        try {
            $rawInput = isset($this->rawInput) && is_string($this->rawInput) ? $this->rawInput : file_get_contents('php://input');
            $params   = json_decode((string) $rawInput, true);
            $postData = $params['arg'];
            $product_data = json_decode($postData['product'], true);
            $payment_type = $postData['payment_type'];
            $student_id = $postData['student_id'];
            $jwtData = $this->getJwtData();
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
            } else {
                // Income / Cash-Bank ledgers picked on the sale screen (optional):
                // checked before anything is saved, same rules as Add Income.
                $this->load->library('IncomeExpenseAccountingService');
                try {
                    $this->incomeexpenseaccountingservice->resolveOptionalLedgers(
                        IncomeExpenseAccountingService::TYPE_INCOME,
                        $postData['ledger_id'] ?? 0,
                        $postData['payment_ledger_id'] ?? 0
                    );
                } catch (InvalidArgumentException $e) {
                    http_response_code('400');
                    echo json_encode(array('Status' => "Failed", 'msg' => $e->getMessage()));
                    return;
                }

                // University stores (M10): items tracked by batch or serial number are issued from the stores, not sold here.
                require_once APPPATH . 'helpers/university_usage_helper.php';
                $tracked = university_tracked_products($this->db, (int) $branchID, array_map(static fn ($p) => (int) ($p['id'] ?? 0), is_array($product_data) ? $product_data : []));
                if ($tracked !== []) {
                    http_response_code('409');
                    echo json_encode(array('Status' => "Failed", 'msg' => 'Tracked by batch or serial number in the university stores: ' . implode(', ', $tracked) . '.'));
                    return;
                }

                // The same sale can arrive twice (double click on a slow network,
                // proxy/browser retry). Serialize sales per student and, if an
                // identical one was just saved, return it instead of saving again.
                $saleLock = 'store_sale_' . md5($this->db->database . '_' . $branchID . '_' . $student_id);
                if ((int) ($this->db->query('SELECT GET_LOCK(?, 10) AS l', [$saleLock])->row()->l ?? 0) !== 1) {
                    http_response_code('409');
                    echo json_encode(array('Status' => "Failed", 'msg' => 'Another sale for this student is in progress, please try again.'));
                    return;
                }
                try {
                    $duplicateReceiptId = $this->StoreModel->findRecentDuplicateStoreSale(
                        $branchID,
                        $student_id,
                        $postData['amount'] - $postData['discount'],
                        $product_data
                    );
                    if ($duplicateReceiptId) {
                        http_response_code('200');
                        echo json_encode(array('Status' => "Success", "data" => $duplicateReceiptId, 'duplicate' => true));
                        return;
                    }
                    $this->saveStoreSale($branchID, $staffID, $role_type, $academy_session_id, $student_id, $postData, $product_data);
                } finally {
                    $this->db->query('SELECT RELEASE_LOCK(?)', [$saleLock]);
                }
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    private function saveStoreSale($branchID, $staffID, $role_type, $academy_session_id, $student_id, array $postData, $product_data)
    {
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
        if ($fees_recipt_id = $this->StoreModel->sell_product($student_id, $payment_reciept, $product_data)) {
            $this->createStoreSalesAccountingVoucher(
                (int)$branchID,
                (int)$staffID,
                (string)$payment_reciept['receipt_date'],
                (array)$postData,
                (array)$payment_reciept,
                (array)$product_data,
                (int)$fees_recipt_id
            );
            http_response_code('200');
            $arr = array('Status' => "Success", "data" => $fees_recipt_id);
        } else {
            http_response_code('400');
            $arr = array('Status' => "failed", 'message' => '!ohh someting went Wrong please try Again');
        }

        echo json_encode($arr);
    }

    private function createStoreSalesAccountingVoucher(
        int $branchID,
        int $staff_id,
        string $receipt_date,
        array $postData,
        array $payment_receipt,
        array $product_data,
        int $receipt_id
    ): ?int {
        $voucher_id = null;
        try {
            $payment_type = trim((string)($postData['payment_type'] ?? 'Cash'));
            $payment_mode_id = $this->Account_model->get_payment_mode_id_by_name($payment_type);

            $cash_ledger = $this->Account_model->get_ledger_by_name('Cash Account',  'asset');
            if (!$cash_ledger) {
                $cash_ledger = $this->Account_model->get_ledger_by_name('Main Cash Account', 'asset');
            }

            $bank_ledger = $this->Account_model->get_ledger_by_name('Main Bank Account', 'asset');
            if (!$bank_ledger) {
                $bank_ledger = $this->Account_model->get_ledger_by_name('State Bank of India', 'asset');
            }

            $product_sales_ledger = $this->Account_model->get_ledger_by_name('Product Sales', 'income');
            $student_receivable_ledger = $this->Account_model->get_ledger_by_name('Student Receivable Account', 'asset');

            $cash_ledger_id = $cash_ledger ? (int)$cash_ledger['id'] : 1;
            $bank_ledger_id = $bank_ledger ? (int)$bank_ledger['id'] : 2;
            $product_sales_ledger_id = $product_sales_ledger ? (int)$product_sales_ledger['id'] : 31;
            $student_receivable_id = $student_receivable_ledger ? (int)$student_receivable_ledger['id'] : 5;

            $is_cash = strtolower($payment_type) === 'cash';
            $payment_ledger_id = $is_cash ? $cash_ledger_id : $bank_ledger_id;

            // Ledgers picked on the sale screen (validated in sellproduct).
            if ((int) ($postData['ledger_id'] ?? 0) > 0) {
                $product_sales_ledger_id = (int) $postData['ledger_id'];
            }
            if ((int) ($postData['payment_ledger_id'] ?? 0) > 0) {
                $payment_ledger_id = (int) $postData['payment_ledger_id'];
            }

            $discount = round(max(0.0, (float) ($postData['discount'] ?? 0)), 2);

            $computedGrossTotal = 0.0;
            foreach ($product_data as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $price = (float) ($row['price'] ?? 0);
                // min_quantity is the sold qty (same field StoreModel::sell_product uses);
                // 'quantity' on the row is the product's stock on hand, not the sale qty.
                $qty = (float) ($row['min_quantity'] ?? 0);
                if ($price <= 0 || $qty <= 0) {
                    continue;
                }
                $computedGrossTotal += ($price * $qty);
            }
            $computedGrossTotal = round($computedGrossTotal, 2);

            $totalPayableAmount = round(max(0.0, (float) ($postData['total_payable_amount'] ?? 0)), 2);
            $net_total = $computedGrossTotal > 0
                ? round(max(0.0, $computedGrossTotal - $discount), 2)
                : $totalPayableAmount;

            $received_amount = round(max(0.0, (float) ($payment_receipt['receipt_amount'] ?? 0)), 2);
            if ($received_amount <= 0) {
                $received_amount_raw = round(max(0.0, (float) ($postData['amount'] ?? 0)), 2);
                $received_amount = ($discount > 0 && $received_amount_raw > $net_total)
                    ? round(max(0.0, $received_amount_raw - $discount), 2)
                    : $received_amount_raw;
            }

            $due_amount = round($net_total - $received_amount, 2);
            if ($due_amount < 0) {
                $due_amount = 0.0;
            }

            $entries = [];
            if ($received_amount > 0) {
                $entries[] = [
                    'ledger_id' => $payment_ledger_id,
                    'amount' => $received_amount,
                    'entry_type' => 'Dr',
                    'line_narration' => 'Store product payment received'
                ];
            }

            if ($due_amount > 0) {
                $entries[] = [
                    'ledger_id' => $student_receivable_id,
                    'amount' => $due_amount,
                    'entry_type' => 'Dr',
                    'line_narration' => 'Student receivable (store sale)'
                ];
            }

            if ($net_total > 0) {
                $entries[] = [
                    'ledger_id' => $product_sales_ledger_id,
                    'amount' => $net_total,
                    'entry_type' => 'Cr',
                    'line_narration' => 'Product sales income'
                ];
            }

            if (count($entries) < 2) {
                return null;
            }

            $voucher_type = 'Receipt';

            $product_names = [];
            foreach ($product_data as $row) {
                if (is_array($row)) {
                    $name = trim((string)($row['product_name'] ?? $row['name'] ?? ''));
                    if ($name !== '') {
                        $product_names[] = $name;
                    }
                }
            }
            $product_names = array_values(array_unique($product_names));

            $narration = 'Store product sale: ' . ($payment_receipt['receipt_no'] ?? '');
            if (!empty($postData['student_id'])) {
                $narration .= ' - Student ID: ' . $postData['student_id'];
            }
            if (!empty($product_names)) {
                $narration .= ' - Items: ' . implode(', ', array_slice($product_names, 0, 5));
            }
            if (!empty($postData['notes'])) {
                $narration .= ' - ' . $postData['notes'];
            }

            $voucher_id = $this->accountingservice->createVoucher([
                'voucher_type' => $voucher_type,
                'date' => $receipt_date,
                'branch_id' => $branchID,
                'created_by' => $staff_id,
                'reference_module' => 'store_sale',
                'reference_id' => $receipt_id,
                'narration' => $narration,
                'payment_mode_id' => $payment_mode_id,
                'entries' => $entries
            ]);
        } catch (Exception $e) {
            log_message('error', 'Accounting Service Error (Store Sale): ' . $e->getMessage());
        }

        return $voucher_id;
    }

    /**
     * Optional Stock Issue fields (see database/store_stock_issue_module.sql).
     * Only keys the client actually sends are returned, so existing
     * add/edit requests write exactly what they wrote before.
     */
    private function stockIssueFields(array $params): array
    {
        $fields = array();
        if (array_key_exists('item_type', $params) && $params['item_type'] !== '') {
            if (!in_array($params['item_type'], array('saleable', 'consumable', 'asset'), true)) {
                $this->response(400, 'Invalid item type. Allowed: saleable, consumable, asset');
            }
            $fields['item_type'] = $params['item_type'];
        }
        if (array_key_exists('cost_price', $params)) {
            if ($params['cost_price'] === '' || $params['cost_price'] === null) {
                $fields['cost_price'] = null;
            } elseif (!is_numeric($params['cost_price']) || $params['cost_price'] < 0) {
                $this->response(400, 'Invalid cost price');
            } else {
                $fields['cost_price'] = round((float) $params['cost_price'], 2);
            }
        }
        foreach (array('expense_ledger_id', 'inventory_ledger_id') as $key) {
            if (array_key_exists($key, $params)) {
                $fields[$key] = (int) $params[$key] > 0 ? (int) $params[$key] : null;
            }
        }
        return $fields;
    }

    public function searchVendorbyName()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $key = $this->input->get('id');
            if ($key != '') {
                if ($data = $this->StoreModel->getvendorbyNameBarcode($branchID, $key)) {
                    http_response_code('200');
                    echo  json_encode($data);
                } else {
                    http_response_code('200');
                    echo  json_encode([]);
                }
            } else {
                http_response_code('200');
                echo  json_encode([]);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function getstoreSellReports()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $academy_session_id = $jwtData['active_session'];
            $class = $this->input->get("class");
            $section = $this->input->get("section");
            $student_id = $this->input->get("student_id");
            $duration = $this->input->get("duration");
            $getstudentSelling = $this->StoreModel->getstudentstoreRecipt($academy_session_id, $branchID, $class, $section, $student_id, $duration);
            foreach ($getstudentSelling as $key => $val) {
                $product_report = $this->StoreModel->getstudentSelling($academy_session_id, $branchID, $val['receipt_id']);
                $getstudentSelling[$key]['product_details'] = $product_report;
            }
            http_response_code('200');
            $arr = array('Status' => "Success", "data" => $getstudentSelling);
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function addStock()
    {
        $this->validateRequest('POST');
        $header = $this->input->request_headers();
        try {
            $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            // University stores (M10): once live, stock comes in only through goods receipts (GRN).
            require_once APPPATH . 'helpers/university_usage_helper.php';
            if (university_stores_live($this->db, (int) $branchID)) {
                $this->response(409, 'University stores are live: stock comes in through goods receipts (GRN), or a "found" adjustment in the stores.');
                return;
            }
            $stackData = array(
                'product_id' => $this->input->post('product_id'),
                'qty' => $this->input->post('qty'),
                'type' => 'IN',
                'tran_date' => $this->input->post('tran_date'),
                'remarks' => $this->input->post('remarks'),
                'reference_no' => $this->input->post('reference_no'),
            );
            if ($this->StoreModel->addStock($stackData, $branchID)) {
                http_response_code('200');
                $arr = array('Status' => "Success", "data" => $stackData);
                echo json_encode($arr);
            } else {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => "Failed to add stock."));
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
