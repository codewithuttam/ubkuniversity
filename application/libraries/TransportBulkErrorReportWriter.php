<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Streams the "download error report" .xlsx for the transport bulk upload.
 * Purely a formatting step: the caller already has the row data from a
 * previous validate/confirm response, so this never touches the database
 * or re-runs validation - it only reshapes the rows the client already saw
 * into a downloadable sheet the admin can correct and re-upload, using the
 * same TransportBulkExcelColumns layout as the export/import so a
 * corrected file re-uploads cleanly.
 */
class TransportBulkErrorReportWriter
{
    public function __construct()
    {
        $ci = &get_instance();
        $ci->load->library('PHPExcel');
        $ci->load->library('PhpExcelOutputGuard');
        $ci->load->library('TransportBulkExcelColumns');
    }

    /**
     * @param array<int,array<string,mixed>> $rows rows in the shape TransportBulkAssignService::validateRows()/importRows() returns
     */
    public function stream(array $rows, array $labels = array()): void
    {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="transport-bulk-upload-errors.xlsx"');
        header('Cache-Control: max-age=0');

        // See PhpExcelOutputGuard's docblock: the Excel2007 writer raises
        // PHP 8.2 deprecation notices this dev environment would otherwise
        // echo into the binary response and corrupt it.
        PhpExcelOutputGuard::run(function () use ($rows, $labels) {
            $workbook = $this->buildWorkbook($rows, $labels);
            $writer = PHPExcel_IOFactory::createWriter($workbook, 'Excel2007');
            $writer->save('php://output');
        });

        exit;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     */
    private function buildWorkbook(array $rows, array $labels = array()): PHPExcel
    {
        $workbook = new PHPExcel();
        $sheet = $workbook->getActiveSheet();
        $sheet->setTitle('Upload Errors');

        $headers = array_merge(array('Excel Row'), TransportBulkExcelColumns::headers($labels), array('Error'));
        foreach ($headers as $index => $label) {
            $sheet->setCellValueByColumnAndRow($index, 1, $label);
        }
        $lastColumn = PHPExcel_Cell::stringFromColumnIndex(count($headers) - 1);
        $sheet->getStyle('A1:' . $lastColumn . '1')->getFont()->setBold(true);

        $excelRow = 2;
        foreach ($rows as $row) {
            if (($row['status'] ?? '') === 'Valid' || ($row['status'] ?? '') === 'Imported') {
                continue;
            }

            $sheet->setCellValueByColumnAndRow(0, $excelRow, $row['row'] ?? '');
            $sheet->setCellValueByColumnAndRow(1, $excelRow, $row['student_id'] ?? '');
            $sheet->setCellValueByColumnAndRow(2, $excelRow, $row['first_name'] ?? '');
            $sheet->setCellValueByColumnAndRow(3, $excelRow, $row['last_name'] ?? '');
            $sheet->setCellValueByColumnAndRow(4, $excelRow, $row['route'] ?? '');
            $sheet->setCellValueByColumnAndRow(5, $excelRow, $row['vehicle'] ?? '');
            $sheet->setCellValueByColumnAndRow(6, $excelRow, $row['stop'] ?? '');
            $sheet->setCellValueByColumnAndRow(7, $excelRow, $row['start_date'] ?? '');
            $sheet->setCellValueByColumnAndRow(8, $excelRow, $row['transport_fee'] ?? '');
            $sheet->setCellValueByColumnAndRow(9, $excelRow, $row['class'] ?? '');
            $sheet->setCellValueByColumnAndRow(10, $excelRow, $row['section'] ?? '');
            $sheet->setCellValueByColumnAndRow(11, $excelRow, $row['message'] ?? '');
            $excelRow++;
        }

        foreach (range(0, count($headers) - 1) as $colIndex) {
            $sheet->getColumnDimensionByColumn($colIndex)->setAutoSize(true);
        }

        return $workbook;
    }
}
