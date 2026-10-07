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
 * Dynamic student Excel export: the client lists the exportable columns
 * (exportColumns), shows them as checkboxes, then posts the ticked keys
 * to exportExcel, which streams an .xlsx holding only those columns.
 * Passwords/tokens are never exportable - see StudentExportModel.
 *
 * Docs: docs/api/student-export-excel.md
 */
class StudentExport extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('StudentExportModel');
    }

    /**
     * GET api/branchapi/student/export-columns
     */
    public function exportColumns()
    {
        $this->validateRequest('GET');
        $this->requireJwtData();

        $this->response(200, 'Exportable student columns.', [
            'columns' => $this->StudentExportModel->getExportableColumns(),
        ]);
    }

    /**
     * POST api/branchapi/student/export-excel
     * Body: { "columns": ["firstname", ...], "class_id": 1, "section_id": 2 }
     */
    public function exportExcel()
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchID = (int) $jwtData['branchID'];

        $allowed = array_column($this->StudentExportModel->getExportableColumns(), 'label', 'key');
        $requested = $params['columns'] ?? [];
        if (!is_array($requested) || empty($requested)) {
            $this->response(422, 'Validation failed.', null, [
                ['field' => 'columns', 'message' => 'Select at least one column to export.'],
            ]);
            return;
        }

        $requested = array_values(array_unique(array_map('strval', $requested)));
        $invalid = array_values(array_diff($requested, array_keys($allowed)));
        if (!empty($invalid)) {
            $this->response(422, 'Validation failed.', null, [
                ['field' => 'columns', 'message' => 'Unknown or non-exportable column(s): ' . implode(', ', $invalid)],
            ]);
            return;
        }

        $classID = !empty($params['class_id']) ? (int) $params['class_id'] : null;
        $sectionID = !empty($params['section_id']) ? (int) $params['section_id'] : null;

        $rows = $this->StudentExportModel->getStudentsForExport($branchID, $requested, $classID, $sectionID);
        if (empty($rows)) {
            $this->response(404, 'No students found for the selected criteria.', null, []);
            return;
        }

        $columns = [];
        foreach ($requested as $key) {
            $columns[$key] = $allowed[$key];
        }

        $this->load->library('StudentExportExcelWriter');
        $this->studentexportexcelwriter->stream($columns, $rows, 'student-data-' . date('Y-m-d') . '.xlsx');
    }
}
