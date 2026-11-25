<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelFee extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('CommonModel');
        $this->load->model('HostelFeeTransactionModel');
        $this->load->model('HostelFeeReceiptModel');
        $this->load->library('HostelFeeService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelFee/generate
    public function generate()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelfeeservice->generateFees(
                $branchID,
                $user['id'],
                (int) ($params['allocation_id'] ?? 0),
                (int) ($params['fee_type_id'] ?? 0),
                (string) ($params['as_of_date'] ?? date('Y-m-d'))
            );
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelFee/collect
    public function collect()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            // Cash/Bank ledger picked on the screen (e.g. HDFC Bank) - optional,
            // same rules as Add Income / fee collection.
            $this->load->library('IncomeExpenseAccountingService');
            try {
                $ledgers = $this->incomeexpenseaccountingservice->resolveOptionalLedgers(
                    IncomeExpenseAccountingService::TYPE_INCOME,
                    0,
                    $params['payment_ledger_id'] ?? 0
                );
            } catch (InvalidArgumentException $e) {
                $this->response(400, $e->getMessage());
                return;
            }

            $result = $this->hostelfeeservice->collectPayment(
                $branchID,
                $user['id'],
                (int) ($params['id'] ?? 0),
                (float) ($params['amount'] ?? 0),
                $params['payment_mode'] ?? null,
                $params['payment_date'] ?? null,
                [
                    'type' => $user['type'],
                    'reference_no' => $params['reference_no'] ?? null,
                    'remarks' => $params['remarks'] ?? null,
                    'discount_amount' => (float) ($params['discount_amount'] ?? 0),
                    'discount_remarks' => $params['discount_remarks'] ?? null,
                    'payment_ledger_id' => (int) ($ledgers['payment_ledger_id'] ?? 0),
                ]
            );
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelFee/editReceipt  (header X-OTP-Code: Google Authenticator code)
    // {receipt_id, reason, amount?, payment_mode?, payment_date?, reference_no?, remarks?,
    //  discount_amount?, discount_remarks?, payment_ledger_id?}  - same fields as collect; omitted = unchanged
    public function editReceipt()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            foreach (['amount', 'discount_amount'] as $numericKey) {
                if (array_key_exists($numericKey, $params) && !is_numeric($params[$numericKey])) {
                    $this->response(400, "{$numericKey} must be a number", []);
                }
            }

            // Cash/Bank ledger picked on the screen - same rules as collect.
            $this->load->library('IncomeExpenseAccountingService');
            try {
                $ledgers = $this->incomeexpenseaccountingservice->resolveOptionalLedgers(
                    IncomeExpenseAccountingService::TYPE_INCOME,
                    0,
                    $params['payment_ledger_id'] ?? 0
                );
            } catch (InvalidArgumentException $e) {
                $this->response(400, $e->getMessage());
                return;
            }

            $changes = array_intersect_key($params, array_flip([
                'amount', 'payment_mode', 'payment_date', 'reference_no', 'remarks',
                'discount_amount', 'discount_remarks',
            ]));
            $changes['payment_ledger_id'] = (int) ($ledgers['payment_ledger_id'] ?? 0);

            $result = $this->hostelfeeservice->editReceipt(
                $branchID,
                $user['id'],
                $user['type'],
                (int) ($params['receipt_id'] ?? 0),
                $changes,
                (string) ($params['reason'] ?? '')
            );
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelFee/delete  {ids: [31, 32]}  (or {id: 31}) - admin login only
    public function delete()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            if ($user['type'] !== 'admin') {
                $this->response(403, 'Only admin can delete hostel fees', []);
            }
            $params = $this->getJsonBody();
            $ids = $params['ids'] ?? (isset($params['id']) ? [$params['id']] : []);
            if (!is_array($ids)) {
                $this->response(400, REQUIRED_FIELD, []);
            }

            $result = $this->hostelfeeservice->deleteFees($branchID, $user['id'], $ids);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelFee/updateDiscount  {id, discount_amount, discount_remarks}
    public function updateDiscount()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();
            if (!isset($params['discount_amount']) || !is_numeric($params['discount_amount'])) {
                $this->response(400, REQUIRED_FIELD, []);
            }

            $result = $this->hostelfeeservice->updateDiscount(
                $branchID,
                $user['id'],
                (int) ($params['id'] ?? 0),
                (float) $params['discount_amount'],
                $params['discount_remarks'] ?? null
            );
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelFee/receipt?id=  (or ?receipt_no=UBK/2026/HST/000001)
    public function receipt()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $id = (int) $this->input->get('id');
            $receiptNo = trim((string) $this->input->get('receipt_no'));
            if ($id <= 0 && $receiptNo === '') {
                $this->response(400, REQUIRED_FIELD, []);
            }

            $data = $this->hostelfeeservice->buildReceipt($branchID, $id, $receiptNo);
            if (!$data) {
                $this->response(404, NO_DATA_FOUND, []);
            }
            $this->response(200, 'Fee receipt', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelFee/receipts?page=1&per_page=10&fee_transaction_id=&student_id=&session_id=&from_date=&to_date=
    public function receipts()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $filters = [
                'fee_transaction_id' => $this->input->get('fee_transaction_id'),
                'student_id' => $this->input->get('student_id'),
                'session_id' => $this->input->get('session_id'),
                'from_date' => $this->input->get('from_date'),
                'to_date' => $this->input->get('to_date'),
            ];

            $totalRows = $this->HostelFeeReceiptModel->countSearch($branchID, $filters);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelFeeReceiptModel->search($branchID, $filters, $offset, $perPage);
            $this->response(200, 'Fee receipt list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelFee/detail?id=
    public function detail()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $id = (int) $this->input->get('id');

            $data = $this->CommonModel->showalldata('hostel_fee_transactions', $id, $branchID);
            if (!$data) {
                $this->response(404, NO_DATA_FOUND, []);
            }
            $this->response(200, 'Fee transaction detail', $data[0]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelFee/list?page=1&per_page=10&fee_transaction_id=&student_id=&allocation_id=&status=&entry_type=&session_id=
    //     &class_id=&section_id=&student_name=&fee_type_id=&category=&hostel_id=&room_id=&from_date=&to_date=
    // status=due returns pending + partial; entry_type = fee | opening_balance; from_date/to_date filter due_date
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $filters = [
                'student_id' => $this->input->get('student_id'),
                'allocation_id' => $this->input->get('allocation_id'),
                'status' => $this->input->get('status'),
                'entry_type' => $this->input->get('entry_type'),
                'session_id' => $this->input->get('session_id'),
                'class_id' => $this->input->get('class_id'),
                'section_id' => $this->input->get('section_id'),
                'student_name' => $this->input->get('student_name'),
                'fee_transaction_id' => $this->input->get('fee_transaction_id'),
                'fee_type_id' => $this->input->get('fee_type_id'),
                'category' => $this->input->get('category'),
                'hostel_id' => $this->input->get('hostel_id'),
                'room_id' => $this->input->get('room_id'),
                'from_date' => $this->input->get('from_date'),
                'to_date' => $this->input->get('to_date'),
            ];
            foreach (['from_date', 'to_date'] as $dateKey) {
                if (!empty($filters[$dateKey]) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters[$dateKey])) {
                    $this->response(400, "{$dateKey} must be YYYY-MM-DD", []);
                }
            }

            $totalRows = $this->HostelFeeTransactionModel->countSearch($branchID, $filters);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelFeeTransactionModel->search($branchID, $filters, $offset, $perPage);
            $this->response(200, 'Fee transaction list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
