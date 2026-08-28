<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Streams the "download error report" .xlsx for the human-readable
 * transport bulk upload (req. #9). Purely a formatting step: the caller
 * already has the row data from a previous validate/confirm response, so
 * this never touches the database or re-runs validation - it only
 * reshapes the rows the client already saw into a downloadable sheet the
 * admin can correct and re-upload.
 */
class TransportBulkErrorReportWriter
{
    public function __construct()
    {
        $ci = &get_instance();
        $ci->load->library('PHPExcel');
        $ci->load->library('PhpExcelOutputGuard');
    }

    /**
     * @param array<int,array<string,mixed>> $rows rows in the shape TransportBulkAssignService::validateRows()/importRows() returns
     */
    public function stream(array $rows): void
    {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="transport-bulk-upload-errors.xlsx"');
        header('Cache-Control: max-age=0');

        // See PhpExcelOutputGuard's docblock: the Excel2007 writer raises
        // PHP 8.2 deprecation notices this dev environment would otherwise
        // echo into the binary response and corrupt it.
        PhpExcelOutputGuard::run(function () use ($rows) {
            $workbook = $this->buildWorkbook($rows);
            $writer = PHPExcel_IOFactory::createWriter($workbook, 'Excel2007');
            $writer->save('php://output');
        });

        exit;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     */
    private function buildWorkbook(array $rows): PHPExcel
    {
        $workbook = new PHPExcel();
        $sheet = $workbook->getActiveSheet();
        $sheet->setTitle('Upload Errors');

        $headers = array('Excel Row', 'Admission No', 'Student Name', 'Route', 'Vehicle', 'Stop', 'Start Date', 'Transport Fee', 'Error');
        foreach ($headers as $index => $label) {
            $sheet->setCellValueByColumnAndRow($index, 1, $label);
        }
        $sheet->getStyle('A1:I1')->getFont()->setBold(true);

        $excelRow = 2;
        foreach ($rows as $row) {
            if (($row['status'] ?? '') === 'Valid' || ($row['status'] ?? '') === 'Imported') {
                continue;
            }

            $sheet->setCellValueByColumnAndRow(0, $excelRow, $row['row'] ?? '');
            $sheet->setCellValueByColumnAndRow(1, $excelRow, $row['admission_no'] ?? '');
            $sheet->setCellValueByColumnAndRow(2, $excelRow, $row['student_name'] ?? '');
            $sheet->setCellValueByColumnAndRow(3, $excelRow, $row['route'] ?? '');
            $sheet->setCellValueByColumnAndRow(4, $excelRow, $row['vehicle'] ?? '');
            $sheet->setCellValueByColumnAndRow(5, $excelRow, $row['stop'] ?? '');
            $sheet->setCellValueByColumnAndRow(6, $excelRow, $row['start_date'] ?? '');
            $sheet->setCellValueByColumnAndRow(7, $excelRow, $row['transport_fee'] ?? '');
            $sheet->setCellValueByColumnAndRow(8, $excelRow, $row['message'] ?? '');
            $excelRow++;
        }

        foreach (range('A', 'I') as $colLetter) {
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        return $workbook;
    }
}
