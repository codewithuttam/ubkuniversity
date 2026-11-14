<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Complete Fees Collection (With Head): the post-payment report that
 * splits every receipt's received amount over its fee heads and totals
 * them per fee group (the groups assigned in Fees Master), as JSON or .xlsx.
 *
 * All maths lives in FeesHeadCollectionReportService; this controller only
 * validates input and picks the output.
 *
 * Docs: docs/api/Complete-fees-collection-Withhead.md
 */
class FeesCollectionHeadReport extends MY_Controller
{
    private const MAX_RANGE_DAYS = 366;
    private const PAYMENT_MODES = ['Cash', 'UPI', 'DD', 'Bank', 'Internet Banking', 'Cheque', 'Payment Gatway', 'online', 'Card'];

    public function __construct()
    {
        parent::__construct();
        $this->load->library('FeesHeadCollectionReportService');
    }

    /**
     * GET api/branchapi/fees-collection-head/report?from_date=2026-05-01&to_date=2026-05-31
     */
    public function report()
    {
        $this->validateRequest('GET');
        $data = $this->buildReportOrFail();
        if ($data === null) {
            return;
        }

        $perPage = (int) ($this->input->get('per_page') ?? 0);
        if ($perPage > 0) {
            $page = max(1, (int) ($this->input->get('page') ?? 1));
            $total = count($data['rows']);
            $data['rows'] = array_slice($data['rows'], ($page - 1) * $perPage, $perPage);
            $data['pagination'] = [
                'page'        => $page,
                'per_page'    => $perPage,
                'total_rows'  => $total,
                'total_pages' => (int) ceil($total / $perPage),
            ];
        }

        $this->response(200, 'Fees collection with head fetched successfully.', $data, []);
    }

    /**
     * GET api/branchapi/fees-collection-head/export?from_date=...&to_date=... (.xlsx download)
     */
    public function exportExcel()
    {
        $this->validateRequest('GET');
        $data = $this->buildReportOrFail();
        if ($data === null) {
            return;
        }

        $this->load->library('FeesHeadCollectionExcelWriter');
        $this->feesheadcollectionexcelwriter->stream($data);
    }

    /**
     * @return array<string,mixed>|null null once an error response was sent
     */
    private function buildReportOrFail(): ?array
    {
        $jwtData = $this->requireJwtData();
        $branchID = (int) $jwtData['branchID'];

        $errors = [];
        $fromDate = $this->dateParam('from_date', date('Y-m-01'), $errors);
        $toDate = $this->dateParam('to_date', date('Y-m-t'), $errors);
        if ($errors === [] && $fromDate > $toDate) {
            $errors[] = ['field' => 'to_date', 'message' => 'to_date must be on or after from_date.'];
        }
        if ($errors === [] && (strtotime($toDate) - strtotime($fromDate)) / 86400 >= self::MAX_RANGE_DAYS) {
            $errors[] = ['field' => 'to_date', 'message' => 'The date range can be at most ' . self::MAX_RANGE_DAYS . ' days.'];
        }

        $modes = [];
        $modeParam = trim((string) ($this->input->get('payment_mode') ?? ''));
        if ($modeParam !== '') {
            $allowed = array_combine(array_map('strtolower', self::PAYMENT_MODES), self::PAYMENT_MODES);
            foreach (explode(',', $modeParam) as $mode) {
                $mode = strtolower(trim($mode));
                if (!isset($allowed[$mode])) {
                    $errors[] = ['field' => 'payment_mode', 'message' => 'Unknown payment mode "' . $mode . '".'];
                    continue;
                }
                $modes[] = $allowed[$mode];
            }
        }

        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);
            return null;
        }

        return $this->feesheadcollectionreportservice->build($branchID, $fromDate, $toDate, [
            'session_id'        => $this->intParam('session_id'),
            'class_id'          => $this->intParam('class_id'),
            'section_id'        => $this->intParam('section_id'),
            'payment_modes'     => array_values(array_unique($modes)),
            'include_admission' => $this->input->get('include_admission') !== '0',
            'show_all_heads'    => $this->input->get('show_all_heads') === '1',
        ]);
    }

    private function dateParam(string $name, string $default, array &$errors): string
    {
        $value = trim((string) ($this->input->get($name) ?? ''));
        if ($value === '') {
            return $default;
        }

        $date = DateTime::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            $errors[] = ['field' => $name, 'message' => $name . ' must be a valid date (YYYY-MM-DD).'];
            return $default;
        }

        return $value;
    }

    private function intParam(string $name): ?int
    {
        $value = $this->input->get($name);

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
