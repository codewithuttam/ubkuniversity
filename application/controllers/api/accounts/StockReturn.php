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
 * Store Stock Return - take back consumables/assets that were handed out
 * through Stock Issue (api/accounts/StockIssue). Stock goes back up and
 * the consumable expense is reversed. Branch/session/user resolution
 * mirrors StockIssue.
 */
class StockReturn extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        require_once APPPATH . 'libraries/StockIssueService.php';
        $this->load->model('StockReturnModel');
        $this->load->model('StockIssueModel');
        $this->load->library('StockReturnService');
        $this->load->helper('main_helper');
    }

    // POST /api/accounts/StockReturn/create   body: {"arg": {...}} or {...}
    public function create()
    {
        $body = $this->validateRequest('POST');
        try {
            $jwtData = (array) $this->getJwtData();
            $params = isset($body['arg']) && is_array($body['arg']) ? $body['arg'] : $body;

            $result = $this->stockreturnservice->createReturn(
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

    // GET /api/accounts/StockReturn/outstanding?issue_id=&staff_id=&department_id=&issue_to_type=&product_id=&item_type=
    // Issued lines not yet fully returned: the return form, and "what does this staff still hold".
    public function outstanding()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $filters = $this->filters(false);
            $itemType = strtolower(trim((string) $this->input->get('item_type')));
            if ($itemType !== '') {
                if (!in_array($itemType, StockIssueService::ISSUABLE_TYPES, true)) {
                    $this->response(400, 'Invalid item type. Allowed: ' . implode(', ', StockIssueService::ISSUABLE_TYPES));
                }
                $filters['item_type'] = $itemType;
            }

            $rows = $this->StockReturnModel->outstandingItems((int) $jwtData['branchID'], $filters);
            $totals = ['quantity' => 0, 'total_cost' => 0.0];
            foreach ($rows as $row) {
                $totals['quantity'] += (int) $row['outstanding_quantity'];
                $totals['total_cost'] += (float) $row['outstanding_cost'];
            }
            $totals['total_cost'] = round($totals['total_cost'], 2);

            $this->response(200, $rows ? 'Outstanding items' : NO_DATA_FOUND, [
                'filters' => $filters,
                'rows' => $rows,
                'totals' => $totals,
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/StockReturn/list?page=1&per_page=10&from_date=&to_date=&issue_id=&issue_to_type=&staff_id=&department_id=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $filters = $this->filters(false);
            $page = max(1, (int) ($this->input->get('page') ?: 1));
            $perPage = max(1, min(100, (int) ($this->input->get('per_page') ?: 10)));

            $totalRows = $this->StockReturnModel->countReturns($branchID, $filters);
            $data = $totalRows > 0
                ? $this->StockReturnModel->listReturns($branchID, $filters, ($page - 1) * $perPage, $perPage)
                : [];
            $this->response(200, $totalRows > 0 ? 'Stock returns' : NO_DATA_FOUND, [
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

    // GET /api/accounts/StockReturn/view?id=
    public function view()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $return = $this->StockReturnModel->getReturn((int) $jwtData['branchID'], (int) $this->input->get('id'));
            if ($return === null) {
                $this->response(404, NO_DATA_FOUND);
            }
            $return['items'] = $this->StockReturnModel->getReturnItems((int) $return['id']);
            $this->response(200, 'Stock return', $return);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/StockReturn/report?from_date=&to_date=&issue_id=&staff_id=&department_id=&issue_to_type=&product_id=
    public function report()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $filters = $this->filters();
            $rows = $this->StockReturnModel->itemReport((int) $jwtData['branchID'], $filters);

            $totals = ['quantity' => 0, 'total_cost' => 0.0, 'expense_reversed' => 0.0];
            foreach ($rows as $row) {
                $totals['quantity'] += (int) $row['quantity'];
                $totals['total_cost'] += (float) $row['total_cost'];
                if ($row['item_type'] === 'consumable') {
                    $totals['expense_reversed'] += (float) $row['total_cost'];
                }
            }
            $totals['total_cost'] = round($totals['total_cost'], 2);
            $totals['expense_reversed'] = round($totals['expense_reversed'], 2);

            $this->response(200, $rows ? 'Stock return report' : NO_DATA_FOUND, [
                'filters' => $filters,
                'rows' => $rows,
                'totals' => $totals,
            ]);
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
     * Shared filters. Dates default to the current month when $defaultDates.
     */
    private function filters(bool $defaultDates = true): array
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

        $issueID = (int) ($this->input->get('issue_id') ?: $this->input->get('stock_issue_id'));
        if ($issueID > 0) {
            $filters['issue_id'] = $issueID;
        }

        $type = strtolower(trim((string) $this->input->get('issue_to_type')));
        if ($type !== '') {
            if (!array_key_exists($type, StockIssueModel::ISSUE_TO_TYPES)) {
                $this->response(400, 'Invalid issue type');
            }
            $filters['issue_to_type'] = $type;
        }
        // staff_id / department_id imply the type.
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
}
