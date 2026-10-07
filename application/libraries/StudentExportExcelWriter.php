<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Streams the dynamic student export (StudentExport::exportExcel) as a
 * single-sheet .xlsx: one bold header row from the chosen column labels,
 * then one row per student. Every value is written as text so phone,
 * Aadhaar and admission numbers keep their leading zeros and never turn
 * into scientific notation.
 */
class StudentExportExcelWriter
{
    public function __construct()
    {
        $ci = &get_instance();
        $ci->load->library('PHPExcel');
        $ci->load->library('PhpExcelOutputGuard');
    }

    /**
     * @param array<string,string> $columns key => heading, in sheet order
     * @param array<int,array<string,mixed>> $rows
     */
    public function stream(array $columns, array $rows, string $fileName = 'student-data.xlsx'): void
    {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        PhpExcelOutputGuard::run(function () use ($columns, $rows) {
            $writer = PHPExcel_IOFactory::createWriter($this->buildWorkbook($columns, $rows), 'Excel2007');
            $writer->save('php://output');
        });

        exit;
    }

    private function buildWorkbook(array $columns, array $rows): PHPExcel
    {
        $workbook = new PHPExcel();
        $sheet = $workbook->getActiveSheet();
        $sheet->setTitle('Students');

        $keys = array_keys($columns);
        foreach (array_values($columns) as $colIndex => $label) {
            $sheet->setCellValueByColumnAndRow($colIndex, 1, $label);
        }
        $lastColumn = PHPExcel_Cell::stringFromColumnIndex(count($keys) - 1);
        $sheet->getStyle('A1:' . $lastColumn . '1')->getFont()->setBold(true);
        $sheet->freezePane('A2');

        foreach ($rows as $rowOffset => $row) {
            foreach ($keys as $colIndex => $key) {
                $sheet->setCellValueExplicitByColumnAndRow(
                    $colIndex,
                    $rowOffset + 2,
                    (string) ($row[$key] ?? ''),
                    PHPExcel_Cell_DataType::TYPE_STRING
                );
            }
        }

        for ($colIndex = 0; $colIndex < count($keys); $colIndex++) {
            $sheet->getColumnDimension(PHPExcel_Cell::stringFromColumnIndex($colIndex))->setAutoSize(true);
        }

        return $workbook;
    }
}
