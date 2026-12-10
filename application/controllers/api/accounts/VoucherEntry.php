<?php
defined('BASEPATH') || exit('No direct script access allowed');

class VoucherEntry extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('VoucherEntryModel');
    }

    public function vouchers(): void
    {
        $method = (string) $this->input->server('REQUEST_METHOD');
        if ($method === 'GET') {
            $this->index();
            return;
        }

        if ($method === 'POST') {
            $this->create();
            return;
        }

        $this->response(405, 'Method not allowed');
    }

    public function voucher(int $id): void
    {
        $method = (string) $this->input->server('REQUEST_METHOD');
        if ($method === 'GET') {
            $this->show($id);
            return;
        }

        if ($method === 'PUT') {
            $this->update($id);
            return;
        }

        if ($method === 'DELETE') {
            $this->delete($id);
            return;
        }

        $this->response(405, 'Method not allowed');
    }

    public function index(): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->getJwtData();

        try {
            $branchId = $jwtData['branchID'];

            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 20);

            $filters = [
                'voucher_type' => $this->input->get('voucher_type'),
                'date_from' => $this->input->get('date_from'),
                'date_to' => $this->input->get('date_to'),
                'ledger_id' => $this->input->get('ledger_id'),
                'voucher_no' => $this->input->get('voucher_no'),
                // Always the caller's own branch; a branch_id query param is ignored.
                'branch_id' => $branchId,
                'fiscal_year_id' => $this->input->get('fiscal_year_id'),
                'search' => $this->input->get('search'),
                'sort_by' => $this->input->get('sort_by'),
                'sort_dir' => $this->input->get('sort_dir'),
            ];

            $filters = $this->normalizeRequestData($filters);
            $filters['branch_id'] = (int) ($filters['branch_id'] ?: $branchId);

            $result = $this->VoucherEntryModel->listVouchers($filters, $page, $perPage);

            $this->response(200, 'Vouchers fetched successfully', $result);
         } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function show(int $id): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->getJwtData();

        try {
            $branchId = $jwtData['branchID'];

            $voucher = $this->VoucherEntryModel->getVoucherById($id);
            if ($voucher === null || (int) ($voucher['voucher']['branch_id'] ?? 0) !== $branchId) {
                $this->response(404, VOUCHER_NOT_FOUND);
            }

            $this->response(200, 'Voucher fetched successfully', $voucher);
         } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function create(): void
    {
        $payload = $this->validateRequest('POST');
        $jwtData = $this->getJwtData();

        try {
            $branchID = $jwtData['branchID'];
            $activeSessionId=$jwtData['active_session'];
            $userId = (int) ($jwtData['ID'] ?? $jwtData['id'] ?? $jwtData['staffID'] ?? 0);
            $payload['branch_id'] = (int) ($payload['branch_id'] ?? $branchID);
            $payload['fiscal_year_id'] =(int) $activeSessionId;

            $id = $this->VoucherEntryModel->createVoucher(
                $payload,
                $userId,
                $this->getClientIpAddress()
            );

            $data = $this->VoucherEntryModel->getVoucherById($id);
            $this->response(200, 'Voucher created successfully', $data);
        } catch (UniversityVoucherLockedException $e) {
            $this->response(409, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            $this->response(400, $e->getMessage());
         } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function update(int $id): void
    {
        $payload = $this->validateRequest('PUT');
        $jwtData = $this->getJwtData();

        try {
            $branchId = $jwtData['branchID'];
            $userId = (int) ($jwtData['ID'] ?? $jwtData['id'] ?? $jwtData['staffID'] ?? 0);
            $payload['branch_id'] = (int) ($payload['branch_id'] ?? $branchId);
            $activeSessionId=$jwtData['active_session'];
            $payload['fiscal_year_id'] =(int) $activeSessionId;

            $ok = $this->VoucherEntryModel->updateVoucher(
                $id,
                $payload,
                $userId,
                $this->getClientIpAddress()
            );
            if (!$ok) {
                $this->response(404, VOUCHER_NOT_FOUND);
            }

            $data = $this->VoucherEntryModel->getVoucherById($id);
            $this->response(200, 'Voucher updated successfully', $data);
        } catch (UniversityVoucherLockedException $e) {
            $this->response(409, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            $this->response(400, $e->getMessage());
         } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function delete(int $id): void
    {
        $this->validateRequest('DELETE');
        $jwtData = $this->getJwtData();

        try {
            $branchID = $jwtData['branchID'];
            $userId = (int) ($jwtData['ID'] ?? $jwtData['id'] ?? $jwtData['staffID'] ?? 0);

            $existing = $this->VoucherEntryModel->getVoucherById($id);
            if ($existing === null || (int) ($existing['voucher']['branch_id'] ?? 0) !== $branchID) {
                $this->response(404, 'Voucher not found');
            }

            $ok = $this->VoucherEntryModel->deleteVoucher($id, $userId, $this->getClientIpAddress());
            if (!$ok) {
                $this->response(404, 'Voucher not found');
            }

            $logEntry = [
                'user_id'     => $userId,
                'user_type'   => (($jwtData['role'] ?? '') === 'school') ? 'admin' : 'staff',
                'module'      => 'Accounts',
                'action_type' => 'DELETE',
                'record_id'   => $id,
                'old_data'    => $existing,
                'new_data'    => [],
                'remarks'     => 'Voucher ' . ($existing['voucher']['voucher_no'] ?? $id) . ' Deleted'
            ];
            $this->load->helper('logs');
            writeLogFile('VoucherDelete', $logEntry, 'INFO=>' . $userId);
            $this->activitylog->save($logEntry);

            $this->response(200, 'Voucher deleted successfully', []);
        } catch (UniversityVoucherLockedException $e) {
            // University finance: posted voucher or closed month (helpers/university_usage_helper.php).
            $this->response(409, $e->getMessage());
         } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function print(int $id): void
    {
        $this->show($id);
    }

    public function nextNumber(): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->getJwtData();

        try {
            $branchID = $jwtData['branchID'];
            $voucherType = (string) $this->input->get('voucher_type');
            $voucherType = trim($voucherType);
            if ($voucherType === '') {
                $this->response(400, REQUIRED_FIELD);
            }
            $voucherNo = $this->VoucherEntryModel->getNextVoucherNumber($voucherType, $branchID);
            $this->response(200, 'Next voucher number generated', ['voucher_no' => $voucherNo]);
         } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function ledgerSearch(): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->getJwtData();

        try {
             $jwtData['branchID'];
            $keyword = (string) $this->input->get('keyword');
            $limit = (int) ($this->input->get('limit') ?: 20);

            $rows = $this->VoucherEntryModel->searchLedgers($keyword, $limit);
            $this->response(200, 'Ledgers fetched successfully', $rows);
         } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function paymentModes(): void
    {
        $this->validateRequest('GET');
         $this->getJwtData();

        try {
            $activeOnly = (string) $this->input->get('active_only');
            $rows = $this->VoucherEntryModel->getPaymentModes($activeOnly !== 'false');
            $this->response(200, 'Payment modes fetched successfully', $rows);
         } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    private function getClientIpAddress(): string
    {
       return $_SERVER['REMOTE_ADDR'];
    }
}
