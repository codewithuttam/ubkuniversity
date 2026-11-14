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
 * Report > Student Report (submenu path Report/StudentListReport): student
 * details for one session with filters, shown on screen and downloadable
 * as Excel or PDF. The user may pick which columns to show; the same
 * filters + columns drive all outputs.
 *
 * Docs: docs/api/student-report.md
 */
class StudentReport extends MY_Controller
{
    private const GENDERS = ['Male', 'Female', 'Other'];
    private const CASTES = ['GENERAL', 'SC', 'ST', 'OBC'];
    private const STATUSES = ['active', 'left', 'all'];
    private const MAX_PER_PAGE = 500;
    private const MAX_EXCEL_ROWS = 20000;
    private const MAX_PDF_ROWS = 1500;     // Dompdf renders ~20 rows/s; keeps a PDF under ~90s

    public function __construct()
    {
        parent::__construct();
        $this->load->model('StudentReportModel');
    }

    /**
     * GET api/branchapi/student-report/filter-options
     */
    public function filterOptions()
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();

        $columns = [];
        foreach (StudentReportModel::COLUMNS as $key => [$label]) {
            $columns[] = ['key' => $key, 'label' => $label, 'default' => in_array($key, StudentReportModel::DEFAULT_COLUMNS, true)];
        }

        $this->response(200, 'Student report filter options fetched successfully.', [
            'active_session_id' => isset($jwtData['active_session']) ? (int) $jwtData['active_session'] : null,
            'genders'           => self::GENDERS,
            'categories'        => self::CASTES,
            'statuses'          => self::STATUSES,
            'columns'           => $columns,
        ] + $this->StudentReportModel->getFilterOptions((int) $jwtData['branchID']), []);
    }

    /**
     * GET api/branchapi/student-report/list?class_id=1&gender=Female&page=1&per_page=50
     */
    public function list()
    {
        $this->validateRequest('GET');
        $ctx = $this->contextOrFail();
        if ($ctx === null) {
            return;
        }

        $perPage = (int) ($this->input->get('per_page') ?? 50);
        $perPage = $perPage > 0 ? min($perPage, self::MAX_PER_PAGE) : 50;
        $page = max(1, (int) ($this->input->get('page') ?? 1));

        $summary = $this->StudentReportModel->getSummary($ctx['branch_id'], $ctx['session_id'], $ctx['filters']);
        $rows = $this->StudentReportModel->getStudents(
            $ctx['branch_id'],
            $ctx['session_id'],
            array_keys($ctx['columns']),
            $ctx['filters'],
            $perPage,
            ($page - 1) * $perPage
        );

        $out = [];
        foreach ($rows as $i => $row) {
            $out[] = ['sl' => ($page - 1) * $perPage + $i + 1] + $this->cleanRow($row, $ctx['columns']);
        }

        $this->response(200, 'Student report fetched successfully.', [
            'session_id' => $ctx['session_id'],
            'filters'    => $ctx['filters'],
            'columns'    => $this->columnList($ctx['columns']),
            'rows'       => $out,
            'summary'    => $summary,
            'pagination' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total_rows'  => $summary['total'],
                'total_pages' => (int) ceil($summary['total'] / $perPage),
            ],
        ], []);
    }

    /**
     * GET api/branchapi/student-report/export-excel (same params as list, no paging)
     */
    public function exportExcel()
    {
        $this->export('excel');
    }

    /**
     * GET api/branchapi/student-report/export-pdf (same params as list, no paging)
     */
    public function exportPdf()
    {
        $this->export('pdf');
    }

    private function export(string $format): void
    {
        $this->validateRequest('GET');
        $ctx = $this->contextOrFail();
        if ($ctx === null) {
            return;
        }

        $limit = $format === 'pdf' ? self::MAX_PDF_ROWS : self::MAX_EXCEL_ROWS;
        $total = $this->StudentReportModel->getSummary($ctx['branch_id'], $ctx['session_id'], $ctx['filters'])['total'];
        if ($total === 0) {
            $this->response(404, 'No students found for the selected filters.', null, []);
            return;
        }
        if ($total > $limit) {
            $this->response(422, 'Too many students for one ' . strtoupper($format) . ' file (' . $total . '). Narrow the filters to ' . $limit . ' or fewer.', null, [
                ['field' => null, 'message' => 'Maximum ' . $limit . ' students per ' . $format . ' export.'],
            ]);
            return;
        }

        $rows = [];
        foreach ($this->StudentReportModel->getStudents($ctx['branch_id'], $ctx['session_id'], array_keys($ctx['columns']), $ctx['filters']) as $row) {
            $row = $this->cleanRow($row, $ctx['columns']);
            foreach (['dob', 'admission_date'] as $dateKey) {
                if (!empty($row[$dateKey]) && strtotime($row[$dateKey]) !== false) {
                    $row[$dateKey] = date('d/m/Y', strtotime($row[$dateKey]));
                }
            }
            $rows[] = $row;
        }

        $report = [
            'school_name' => $this->StudentReportModel->getBranchName($ctx['branch_id']),
            'title'       => 'Student Report - ' . $ctx['session_name'] . ' (' . count($rows) . ' students)',
            'filter_text' => $this->filterText($ctx) . ' | Generated ' . date('d/m/Y h:i A'),
            'columns'     => $ctx['columns'],
            'rows'        => $rows,
        ];

        if ($format === 'pdf') {
            set_time_limit(180);
        }
        $this->load->library('StudentReportExportWriter');
        $fileName = 'student-report-' . date('Y-m-d') . ($format === 'pdf' ? '.pdf' : '.xlsx');
        if ($format === 'pdf') {
            $this->studentreportexportwriter->streamPdf($report, $fileName);
        } else {
            $this->studentreportexportwriter->streamExcel($report, $fileName);
        }
    }

    /**
     * Validates every filter/column param once for list and both exports.
     *
     * @return array<string,mixed>|null null once a 422 was sent
     */
    private function contextOrFail(): ?array
    {
        $jwtData = $this->requireJwtData();
        $branchID = (int) $jwtData['branchID'];
        $errors = [];

        $sessionID = $this->intParam('session_id') ?? (int) ($jwtData['active_session'] ?? 0);
        if ($sessionID <= 0) {
            $errors[] = ['field' => 'session_id', 'message' => 'session_id is required (no active session on this login).'];
        }

        $status = strtolower(trim((string) ($this->input->get('status') ?? 'active')));
        if (!in_array($status, self::STATUSES, true)) {
            $errors[] = ['field' => 'status', 'message' => 'status must be one of: ' . implode(', ', self::STATUSES) . '.'];
        }

        $filters = [
            'class_id'        => $this->intParam('class_id'),
            'section_id'      => $this->intParam('section_id'),
            'gender'          => $this->enumParam('gender', self::GENDERS, $errors),
            'caste'           => $this->enumParam('caste', self::CASTES, $errors),
            'fee_category_id' => $this->intParam('fee_category_id'),
            'religion'        => $this->textParam('religion', 100),
            'blood_group'     => $this->textParam('blood_group', 20),
            'admission_from'  => $this->dateParam('admission_from', $errors),
            'admission_to'    => $this->dateParam('admission_to', $errors),
            'search'          => $this->textParam('search', 100),
            'status'          => $status,
        ];
        if ($filters['admission_from'] !== null && $filters['admission_to'] !== null && $filters['admission_from'] > $filters['admission_to']) {
            $errors[] = ['field' => 'admission_to', 'message' => 'admission_to must be on or after admission_from.'];
        }

        $columns = $this->columnsParam($errors);

        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);
            return null;
        }

        $options = $this->StudentReportModel->getFilterOptions($branchID);
        $sessionName = '';
        foreach ($options['sessions'] as $session) {
            if ($session['id'] === $sessionID) {
                $sessionName = $session['name'];
            }
        }

        return [
            'branch_id'    => $branchID,
            'session_id'   => $sessionID,
            'session_name' => $sessionName !== '' ? $sessionName : 'Session #' . $sessionID,
            'filters'      => $filters,
            'columns'      => $columns,
            'options'      => $options,
        ];
    }

    /**
     * ?columns=admission_no,student_name,class ... (default: DEFAULT_COLUMNS)
     *
     * @return array<string,string> key => label, in requested order
     */
    private function columnsParam(array &$errors): array
    {
        $param = trim((string) ($this->input->get('columns') ?? ''));
        $keys = $param === '' ? StudentReportModel::DEFAULT_COLUMNS : array_values(array_unique(array_filter(array_map('trim', explode(',', $param)))));

        $columns = [];
        foreach ($keys as $key) {
            if (!isset(StudentReportModel::COLUMNS[$key])) {
                $errors[] = ['field' => 'columns', 'message' => 'Unknown column "' . $key . '".'];
                continue;
            }
            $columns[$key] = StudentReportModel::COLUMNS[$key][0];
        }
        if ($columns === [] && $errors === []) {
            $errors[] = ['field' => 'columns', 'message' => 'Select at least one column.'];
        }

        return $columns;
    }

    /**
     * @param array<string,string> $columns
     * @return array<string,mixed>
     */
    private function cleanRow(array $row, array $columns): array
    {
        $out = ['student_id' => (int) $row['student_id']];
        foreach (array_keys($columns) as $key) {
            $out[$key] = $row[$key] === null ? '' : trim((string) $row[$key]);
        }
        // 0000-00-00 and the 1899-11-30 left by old Excel imports mean "not entered".
        foreach (['dob', 'admission_date'] as $dateKey) {
            if (isset($out[$dateKey]) && $out[$dateKey] !== '' && $out[$dateKey] < '1900-01-01') {
                $out[$dateKey] = '';
            }
        }

        return $out;
    }

    /**
     * @param array<string,string> $columns
     * @return array<int,array{key:string,label:string}>
     */
    private function columnList(array $columns): array
    {
        $out = [];
        foreach ($columns as $key => $label) {
            $out[] = ['key' => $key, 'label' => $label];
        }

        return $out;
    }

    /** "Class: I | Gender: Female | ..." for the export header. */
    private function filterText(array $ctx): string
    {
        $f = $ctx['filters'];
        $nameOf = static function (array $list, ?int $id): string {
            foreach ($list as $item) {
                if ($item['id'] === $id) {
                    return $item['name'];
                }
            }

            return '#' . $id;
        };

        $parts = [];
        if ($f['class_id'] !== null) {
            $parts[] = 'Class: ' . $nameOf($ctx['options']['classes'], $f['class_id']);
        }
        if ($f['section_id'] !== null) {
            $parts[] = 'Section: ' . $nameOf($ctx['options']['sections'], $f['section_id']);
        }
        foreach (['gender' => 'Gender', 'caste' => 'Category', 'religion' => 'Religion', 'blood_group' => 'Blood Group'] as $key => $label) {
            if ($f[$key] !== null) {
                $parts[] = $label . ': ' . $f[$key];
            }
        }
        if ($f['fee_category_id'] !== null) {
            $parts[] = 'Fees Category: ' . $nameOf($ctx['options']['fee_categories'], $f['fee_category_id']);
        }
        if ($f['admission_from'] !== null || $f['admission_to'] !== null) {
            $parts[] = 'Admission: ' . ($f['admission_from'] ?? '...') . ' to ' . ($f['admission_to'] ?? '...');
        }
        if ($f['search'] !== null) {
            $parts[] = 'Search: "' . $f['search'] . '"';
        }
        $parts[] = 'Status: ' . ucfirst($f['status']);

        return implode(' | ', $parts);
    }

    private function enumParam(string $name, array $allowed, array &$errors): ?string
    {
        $value = trim((string) ($this->input->get($name) ?? ''));
        if ($value === '') {
            return null;
        }
        foreach ($allowed as $option) {
            if (strcasecmp($option, $value) === 0) {
                return $option;
            }
        }
        $errors[] = ['field' => $name, 'message' => $name . ' must be one of: ' . implode(', ', $allowed) . '.'];

        return null;
    }

    private function dateParam(string $name, array &$errors): ?string
    {
        $value = trim((string) ($this->input->get($name) ?? ''));
        if ($value === '') {
            return null;
        }
        $date = DateTime::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            $errors[] = ['field' => $name, 'message' => $name . ' must be a valid date (YYYY-MM-DD).'];
            return null;
        }

        return $value;
    }

    private function textParam(string $name, int $maxLength): ?string
    {
        $value = trim((string) ($this->input->get($name) ?? ''));

        return $value === '' ? null : mb_substr($value, 0, $maxLength);
    }

    private function intParam(string $name): ?int
    {
        $value = $this->input->get($name);

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
