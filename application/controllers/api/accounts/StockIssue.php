<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/

/**
 * Store Stock Issue - issue consumables/assets to staff or departments
 * without payment. Separate from the Student Sale flow
 * (api/accounts/Product/sellproduct), which is unchanged.
 * Branch/session/user resolution mirrors Product::sellproduct.
 */
class StockIssue extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('StockIssueModel');
        $this->load->library('StockIssueService');
        $this->load->helper('main_helper');
    }

    // POST /api/accounts/StockIssue/create   body: {"arg": {...}} or {...}
    public function create()
    {
        $body = $this->validateRequest('POST');
        try {
            $jwtData = (array) $this->getJwtData();
            $params = isset($body['arg']) && is_array($body['arg']) ? $body['arg'] : $body;
            // University stores (M10): items tracked by batch or serial number are issued from the stores.
            require_once APPPATH . 'helpers/university_usage_helper.php';
            $lines = $params['products'] ?? ($params['product'] ?? []);
            $lines = is_string($lines) ? (json_decode($lines, true) ?: []) : (is_array($lines) ? $lines : []);
            $tracked = university_tracked_products($this->db, (int) $jwtData['branchID'], array_map(static fn ($l) => is_array($l) ? (int) ($l['product_id'] ?? ($l['id'] ?? 0)) : 0, $lines));
            if ($tracked !== []) {
                $this->response(409, 'Tracked by batch or serial number in the university stores; issue them there: ' . implode(', ', $tracked) . '.');
                return;
            }

            $result = $this->stockissueservice->createIssue(
                (int) $jwtData['branchID'],
                (int) ($jwtData['active_session'] ?? 0),
                $this->userContext($jwtData),
                $params
            );
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/StockIssue/products?search=
    // Issuable (consumable/asset) products with available stock, unit and cost.
    public function products()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $data = $this->StockIssueModel->issuableProducts(
                (int) $jwtData['branchID'],
                StockIssueService::ISSUABLE_TYPES,
                trim((string) $this->input->get('search'))
            );
            $this->response(200, $data ? 'Products' : NO_DATA_FOUND, $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/StockIssue/recipients?type=staff|department&search=
    public function recipients()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $type = strtolower(trim((string) $this->input->get('type')));
            if (!array_key_exists($type, StockIssueModel::ISSUE_TO_TYPES)) {
                $this->response(400, 'Invalid issue type. Allowed: ' . implode(', ', array_keys(StockIssueModel::ISSUE_TO_TYPES)));
            }
            $data = $this->StockIssueModel->searchRecipients($type, (int) $jwtData['branchID'], trim((string) $this->input->get('search')));
            $this->response(200, $data ? 'Recipients' : NO_DATA_FOUND, $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/StockIssue/issueTypes
    public function issueTypes()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $this->response(200, 'Issue types', array_keys(StockIssueModel::ISSUE_TO_TYPES));
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/StockIssue/ledgers  - options for Product Master mapping
    public function ledgers()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $this->response(200, 'Ledgers', [
                'expense_ledgers' => $this->StockIssueModel->ledgersByNature('expense'),
                'inventory_ledgers' => $this->StockIssueModel->ledgersByNature('asset'),
                'defaults' => [
                    'expense_ledger' => $this->StockIssueModel->getLedgerByCode(StockIssueAccountingService::DEFAULT_EXPENSE_LEDGER_CODE),
                    'inventory_ledger' => $this->StockIssueModel->getLedgerByCode(StockIssueAccountingService::DEFAULT_INVENTORY_LEDGER_CODE),
                ],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/StockIssue/list?page=1&per_page=10&from_date=&to_date=&issue_to_type=&staff_id=&department_id=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $filters = $this->reportFilters(false);
            $page = max(1, (int) ($this->input->get('page') ?: 1));
            $perPage = max(1, min(100, (int) ($this->input->get('per_page') ?: 10)));

            $totalRows = $this->StockIssueModel->countIssues($branchID, $filters);
            $data = $totalRows > 0
                ? $this->StockIssueModel->listIssues($branchID, $filters, ($page - 1) * $perPage, $perPage)
                : [];
            foreach ($data as &$row) {
                $row['return_status'] = $this->returnStatus($row);
            }
            unset($row);
            $this->response(200, $totalRows > 0 ? 'Stock issues' : NO_DATA_FOUND, [
                'data' => $data,
                'pagination' => [
                    'current_page' => $page,
                    'total_pages' => (int) max(1, ceil($totalRows / $perPage)),
                    'total_rows' => $totalRows,
                ],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/StockIssue/view?id=
    public function view()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $issue = $this->StockIssueModel->getIssue((int) $jwtData['branchID'], (int) $this->input->get('id'));
            if ($issue === null) {
                $this->response(404, NO_DATA_FOUND);
            }
            $issue['return_status'] = $this->returnStatus($issue);
            $issue['items'] = $this->StockIssueModel->getIssueItems((int) $issue['id']);
            $this->response(200, 'Stock issue', $issue);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/StockIssue/report?from_date=&to_date=&staff_id=&department_id=&product_id=&issue_to_type=
    public function report()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $filters = $this->reportFilters();
            $rows = $this->StockIssueModel->itemReport((int) $jwtData['branchID'], $filters);
            $this->response(200, $rows ? 'Stock issue report' : NO_DATA_FOUND, [
                'filters' => $filters,
                'rows' => $rows,
                'totals' => $this->sumRows($rows),
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/StockIssue/staffHistory?staff_id=&from_date=&to_date=
    public function staffHistory()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $staffID = (int) $this->input->get('staff_id');
            if ($staffID <= 0) {
                $this->response(400, 'Please select a staff member');
            }
            $filters = $this->reportFilters();
            $filters['issue_to_type'] = 'staff';
            $filters['issue_to_id'] = $staffID;
            $rows = $this->StockIssueModel->itemReport($branchID, $filters);

            $byProduct = [];
            foreach ($rows as $row) {
                $key = (int) $row['product_id'];
                $byProduct[$key] = $byProduct[$key] ?? [
                    'product_id' => $key,
                    'product_name' => $row['product_name'],
                    'unit_name' => $row['unit_name'],
                    'quantity' => 0,
                    'returned_quantity' => 0,
                    'outstanding_quantity' => 0,
                    'total_cost' => 0.0,
                ];
                $byProduct[$key]['quantity'] += (int) $row['quantity'];
                $byProduct[$key]['returned_quantity'] += (int) $row['returned_quantity'];
                $byProduct[$key]['outstanding_quantity'] += (int) $row['outstanding_quantity'];
                $byProduct[$key]['total_cost'] = round($byProduct[$key]['total_cost'] + (float) $row['total_cost'], 2);
            }

            $this->response(200, $rows ? 'Staff issue history' : NO_DATA_FOUND, [
                'filters' => $filters,
                'staff' => $this->StockIssueModel->findRecipient('staff', $staffID, $branchID),
                'rows' => $rows,
                'product_summary' => array_values($byProduct),
                'totals' => $this->sumRows($rows),
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/StockIssue/departmentConsumption?from_date=&to_date=&department_id=&product_id=
    public function departmentConsumption()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $filters = $this->reportFilters();
            $rows = $this->StockIssueModel->departmentConsumption((int) $jwtData['branchID'], $filters);
            $this->response(200, $rows ? 'Department consumption' : NO_DATA_FOUND, [
                'filters' => $filters,
                'rows' => $rows,
                'totals' => $this->sumRows($rows),
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/StockIssue/expenseReport?from_date=&to_date=&staff_id=&department_id=&product_id=
    // Consumable lines only (internal consumption at cost). Issues post no
    // voucher, so there is nothing to reconcile; key kept for API compatibility.
    public function expenseReport()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $filters = $this->reportFilters();
            $filters['item_type'] = 'consumable';
            $rows = $this->StockIssueModel->itemReport($branchID, $filters);

            $this->response(200, $rows ? 'Consumable expense report' : NO_DATA_FOUND, [
                'filters' => $filters,
                'rows' => $rows,
                'totals' => $this->sumRows($rows),
                'reconciliation' => null,
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/StockIssue/stockMovement?from_date=&to_date=&product_id=
    // Opening / Purchase / Sale / Stock Issue / Adjustment / Closing per product.
    public function stockMovement()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $filters = $this->reportFilters();
            $rows = $this->StockIssueModel->stockMovement(
                (int) $jwtData['branchID'],
                $filters['from_date'],
                $filters['to_date'],
                (int) ($filters['product_id'] ?? 0)
            );
            $this->response(200, $rows ? 'Stock movement' : NO_DATA_FOUND, ['filters' => $filters, 'rows' => $rows]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    private function userContext(array $jwtData): array
    {
        return [
            'id' => (int) $jwtData['ID'],
            'role' => ($jwtData['role'] ?? '') === 'school' ? 'Branch_manager' : 'Employee',
        ];
    }

    /**
     * Shared report filters. Dates default to the current month.
     */
    private function reportFilters(bool $defaultDates = true): array
    {
        $filters = [];
        foreach (['from_date', 'to_date'] as $key) {
            $value = trim((string) $this->input->get($key));
            if ($value !== '') {
                $parsed = DateTime::createFromFormat('!Y-m-d', $value);
                if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
                    $this->response(400, "Invalid {$key} (expected YYYY-MM-DD)");
                }
                $filters[$key] = $value;
            }
        }
        if ($defaultDates) {
            $filters['from_date'] = $filters['from_date'] ?? date('Y-m-01');
            $filters['to_date'] = $filters['to_date'] ?? date('Y-m-d');
        }

        $type = strtolower(trim((string) $this->input->get('issue_to_type')));
        if ($type !== '') {
            if (!array_key_exists($type, StockIssueModel::ISSUE_TO_TYPES)) {
                $this->response(400, 'Invalid issue type');
            }
            $filters['issue_to_type'] = $type;
        }
        // staff_id / department_id imply the issue type.
        foreach (array_keys(StockIssueModel::ISSUE_TO_TYPES) as $recipientType) {
            $id = (int) $this->input->get($recipientType . '_id');
            if ($id > 0) {
                $filters['issue_to_type'] = $recipientType;
                $filters['issue_to_id'] = $id;
            }
        }

        $productID = (int) $this->input->get('product_id');
        if ($productID > 0) {
            $filters['product_id'] = $productID;
        }
        return $filters;
    }

    private function sumRows(array $rows): array
    {
        $quantity = 0;
        $returned = 0;
        $cost = 0.0;
        foreach ($rows as $row) {
            $quantity += (int) $row['quantity'];
            $returned += (int) ($row['returned_quantity'] ?? 0);
            $cost += (float) $row['total_cost'];
        }
        return [
            'quantity' => $quantity,
            'returned_quantity' => $returned,
            'outstanding_quantity' => $quantity - $returned,
            'total_cost' => round($cost, 2),
        ];
    }

    /**
     * none | partial | full, from the issued_quantity / returned_quantity
     * totals that listIssues / getIssue select.
     */
    private function returnStatus(array $issue): string
    {
        $returned = (int) ($issue['returned_quantity'] ?? 0);
        if ($returned <= 0) {
            return 'none';
        }
        return $returned >= (int) ($issue['issued_quantity'] ?? 0) ? 'full' : 'partial';
    }
}
