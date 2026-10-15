<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/staff_separation/StaffSeparationService.php';

/**
 * Staff Leaving / Employee Separation + final salary settlement API.
 * Routes: application/config/routes.php (api/staff_separation/...).
 * Docs: docs/api/STAFF_SEPARATION_API.md.
 *
 * - Tenant: selected by the Db_switcher hook from the validated JWT;
 *   nothing here reads a schema or branch from the request.
 * - Access: branch administrator only (JWT role "school"), the same rule
 *   Staff::staff_deactive() and the attendance penalty removal use.
 * - Responses: {Status, message, data, errors} envelope.
 * - Needs database/staff_separation_migration.sql; answers 503 until then.
 */
class StaffSeparations extends MY_Controller
{
    private const DEFAULT_LIMIT = 20;
    private const MAX_LIMIT = 100;

    private ?StaffSeparationService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('StaffSeparationModel');
        $this->load->model('HumanResourceModel');
        $this->load->model('Account_model');
        $this->load->library('AccountingService');
        $this->load->helper('main_helper');
        $this->load->helper('payrole_helper');
    }

    /** GET api/staff_separation/separations | POST api/staff_separation/separations */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', function (array $actor) {
                return $this->service()->create($actor, $this->body());
            }, 'Separation created.');

            return;
        }
        $this->handle('GET', function (array $actor) {
            [$page, $limit, $offset] = $this->paging();
            $filters = $this->queryFilters(['status', 'separation_type', 'department', 'settlement_status', 'from', 'to', 'search']);
            $result = $this->service()->listSeparations($actor, $filters, $offset, $limit);

            return ['items' => $result['rows'], 'pagination' => $this->paginationMeta($result['total'], $page, $limit)];
        }, 'Separations.');
    }

    /** GET api/staff_separation/eligible-staff?search= */
    public function eligibleStaff()
    {
        $this->handle('GET', function (array $actor) {
            return $this->service()->eligibleStaff($actor, (string) $this->input->get('search', true), 50);
        }, 'Employees eligible for separation.');
    }

    /** GET | PUT api/staff_separation/separations/{id} */
    public function separation(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', function (array $actor) use ($id) {
                return $this->service()->update($actor, (int) $id, $this->body());
            }, 'Separation updated.');

            return;
        }
        $this->handle('GET', function (array $actor) use ($id) {
            return $this->service()->detail($actor, (int) $id);
        }, 'Separation details.');
    }

    /**
     * POST api/staff_separation/separations/{id}/{action}
     * action: approve | reject | cancel | reopen | correct | finalize
     *       | settlement/calculate | settlement/approve | settlement/pay
     */
    public function action(string $id, string $action)
    {
        $map = [
            'approve'              => ['approve', 'Separation approved.'],
            'reject'               => ['reject', 'Separation rejected.'],
            'cancel'               => ['cancel', 'Separation cancelled.'],
            'reopen'               => ['reopen', 'Separation reopened.'],
            'correct'              => ['correct', 'Correction opened.'],
            'finalize'             => ['finalize', 'Separation finalized.'],
            'settlement-calculate' => ['calculateSettlement', 'Settlement calculated.'],
            'settlement-approve'   => ['approveSettlement', 'Settlement approved.'],
            'settlement-pay'       => ['paySettlement', 'Settlement payment recorded.'],
        ];
        if (!isset($map[$action])) {
            $this->response(404, 'Unknown action.', null, [['field' => null, 'message' => 'Unknown action.', 'code' => 'NOT_FOUND']]);

            return;
        }
        [$method, $message] = $map[$action];
        $this->handle('POST', function (array $actor) use ($id, $method) {
            return $this->service()->{$method}($actor, (int) $id, $this->body());
        }, $message);
    }

    // ------------------------------------------------------------------

    private function handle(string $method, callable $action, string $message): void
    {
        try {
            if ($this->input->server('REQUEST_METHOD') !== $method) {
                throw new StaffSeparationException(405, 'Method not allowed.', 'METHOD_NOT_ALLOWED');
            }
            $actor = $this->actor();
            if (!$this->StaffSeparationModel->isAvailable()) {
                throw new StaffSeparationException(503, 'Staff separation is not set up for this school yet. Run database/staff_separation_migration.sql.', 'MODULE_NOT_INSTALLED');
            }
            $this->response(200, $message, $action($actor), []);
        } catch (StaffSeparationException $exception) {
            $this->response($exception->getHttpCode(), $exception->getMessage(), null, $exception->getErrors());
        } catch (Throwable $throwable) {
            $errorId = bin2hex(random_bytes(6));
            $this->logApiError('staff_separation', $errorId, $throwable);
            $this->response(500, 'Something went wrong. Please try again or contact support with error id ' . $errorId . '.', null, [['field' => null, 'message' => 'Server error.', 'code' => 'SERVER_ERROR', 'error_id' => $errorId]]);
        }
    }

    /**
     * @return array{id:int,branch_id:int,session_id:int,ip:?string}
     */
    private function actor(): array
    {
        try {
            $jwt = (array) $this->getJwtData();
        } catch (Throwable $throwable) {
            throw new StaffSeparationException(401, 'Unauthorized', 'UNAUTHORIZED');
        }
        $branchID = (int) ($jwt['branchID'] ?? 0);
        if ($branchID <= 0 || (int) ($jwt['ID'] ?? 0) <= 0) {
            throw new StaffSeparationException(401, 'Unauthorized', 'UNAUTHORIZED');
        }
        if (($jwt['role'] ?? '') !== 'school') {
            throw new StaffSeparationException(403, 'Only a branch administrator can manage staff separations.', 'FORBIDDEN');
        }

        return [
            'id'         => (int) $jwt['ID'],
            'branch_id'  => $branchID,
            'session_id' => (int) ($jwt['active_session'] ?? 0),
            // REMOTE_ADDR directly: CI3's ip_address() raises a PHP 8.2 deprecation notice.
            'ip'         => isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null,
        ];
    }

    private function service(): StaffSeparationService
    {
        if ($this->service === null) {
            $engine = static function (int $staffID, int $branchID, int $sessionID, int $month, int $year): array {
                return Payrole_helper::getStaffPayrole($month, $year, $staffID, $sessionID, $branchID);
            };
            $numbers = static function (int $branchID): string {
                return voucherNumber($branchID);
            };
            $this->service = new StaffSeparationService(
                $this->StaffSeparationModel,
                $engine,
                date('Y-m-d'),
                $numbers,
                function (array $payment): void {
                    $this->createAccountingVoucher($payment);
                }
            );
        }

        return $this->service;
    }

    /**
     * Same ledgers and fallbacks as HumanResource::createStaffPayrollAccountingVoucher().
     * Runs after the payment transaction commits; a failure is logged and
     * never undoes the recorded payment (existing payroll behaviour).
     */
    private function createAccountingVoucher(array $payment): void
    {
        try {
            $mode = (string) $payment['payment_mode'];
            $cash = $this->Account_model->get_ledger_by_name('Cash Account', 'asset')
                ?: $this->Account_model->get_ledger_by_name('Main Cash Account', 'asset');
            $bank = $this->Account_model->get_ledger_by_name('Main Bank Account', 'asset')
                ?: $this->Account_model->get_ledger_by_name('State Bank of India', 'asset');
            $expense = $this->Account_model->get_ledger_by_name('Staff Salary Expense', 'expense');
            $paymentLedger = strtolower($mode) === 'cash' ? ($cash ? (int) $cash['id'] : 1) : ($bank ? (int) $bank['id'] : 2);
            $amount = round((float) $payment['amount'], 2);

            $this->accountingservice->createVoucher([
                'voucher_type'     => 'Payment',
                'date'             => $payment['payment_date'],
                'branch_id'        => $payment['branch_id'],
                'created_by'       => $payment['user_id'],
                'reference_module' => 'staff_separation',
                'reference_id'     => $payment['settlement_id'],
                'narration'        => 'Staff final settlement - ' . $payment['staff_name'] . ($payment['note'] !== '' ? ' - ' . $payment['note'] : ''),
                'payment_mode_id'  => $this->Account_model->get_payment_mode_id_by_name($mode),
                'entries'          => [
                    ['ledger_id' => $expense ? (int) $expense['id'] : 14, 'amount' => $amount, 'entry_type' => 'Dr', 'line_narration' => 'Staff final settlement'],
                    ['ledger_id' => $paymentLedger, 'amount' => $amount, 'entry_type' => 'Cr', 'line_narration' => 'Settlement paid via ' . $mode],
                ],
            ]);
        } catch (Throwable $throwable) {
            log_message('error', 'Accounting Service Error (Staff separation settlement ' . $payment['settlement_id'] . '): ' . $throwable->getMessage());
        }
    }

    /**
     * @return array{0:int,1:int,2:int} [page, limit, offset]
     */
    private function paging(): array
    {
        $page = max(1, (int) ($this->input->get('page') ?: 1));
        $limit = max(1, min(self::MAX_LIMIT, (int) ($this->input->get('limit') ?: self::DEFAULT_LIMIT)));

        return [$page, $limit, ($page - 1) * $limit];
    }

    /**
     * @param list<string> $keys
     * @return array<string,string>
     */
    private function queryFilters(array $keys): array
    {
        $filters = [];
        foreach ($keys as $key) {
            $value = $this->input->get($key, true);
            if ($value !== null && $value !== '' && is_scalar($value)) {
                $filters[$key] = trim((string) $value);
            }
        }

        return $filters;
    }

    /**
     * JSON request body (object). Values are validated by the service and
     * only ever stored through the query builder.
     */
    private function body(): array
    {
        $raw = $this->getRawRequestBody();
        if ($raw === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new StaffSeparationException(400, 'The request body must be a JSON object.', 'INVALID_JSON');
        }

        return $this->normalizeRequestData($data);
    }
}
