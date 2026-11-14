<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Excel / PDF downloads for the Student Report page. Both outputs get the
 * same header block (school name, title, filters in use, generated time)
 * and the same columns the user picked on screen.
 *
 * Docs: docs/api/student-report.md
 */
class StudentReportExportWriter
{
    public function __construct()
    {
        $ci = &get_instance();
        $ci->load->library('PHPExcel');
        $ci->load->library('PhpExcelOutputGuard');
    }

    /**
     * @param array{school_name:string,title:string,filter_text:string,columns:array<string,string>,rows:array<int,array<string,mixed>>} $report
     */
    public function streamExcel(array $report, string $fileName): void
    {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        PhpExcelOutputGuard::run(function () use ($report) {
            PHPExcel_IOFactory::createWriter($this->buildWorkbook($report), 'Excel2007')->save('php://output');
        });

        exit;
    }

    /**
     * @param array{school_name:string,title:string,filter_text:string,columns:array<string,string>,rows:array<int,array<string,mixed>>} $report
     */
    public function streamPdf(array $report, string $fileName): void
    {
        $pdf = $this->renderPdf($this->pdfHtml($report), count($report['columns']) > 7 ? 'landscape' : 'portrait');

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }

    private function buildWorkbook(array $report): PHPExcel
    {
        $workbook = new PHPExcel();
        $sheet = $workbook->getActiveSheet();
        $sheet->setTitle('Student Report');

        $keys = array_keys($report['columns']);
        $lastLetter = PHPExcel_Cell::stringFromColumnIndex(count($keys));   // +1 for Sl

        $sheet->setCellValue('A1', $report['school_name']);
        $sheet->setCellValue('A2', $report['title']);
        $sheet->setCellValue('A3', $report['filter_text']);
        foreach ([1, 2, 3] as $row) {
            $sheet->mergeCells('A' . $row . ':' . $lastLetter . $row);
        }
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A2')->getFont()->setBold(true);
        $sheet->getStyle('A3')->getFont()->setItalic(true);
        $sheet->getStyle('A1:A3')->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);

        $headerRow = 5;
        $sheet->setCellValue('A' . $headerRow, 'Sl');
        foreach (array_values($report['columns']) as $i => $label) {
            $sheet->setCellValueByColumnAndRow($i + 1, $headerRow, $label);
        }
        $headerRange = 'A' . $headerRow . ':' . $lastLetter . $headerRow;
        $sheet->getStyle($headerRange)->getFont()->setBold(true);
        $sheet->getStyle($headerRange)->getFill()->setFillType(PHPExcel_Style_Fill::FILL_SOLID)->getStartColor()->setARGB('FFDDEBF7');

        $row = $headerRow;
        foreach ($report['rows'] as $index => $student) {
            $row++;
            $sheet->setCellValue('A' . $row, $index + 1);
            foreach ($keys as $i => $key) {
                // Text cells keep leading zeros in phone / admission numbers.
                $sheet->setCellValueExplicitByColumnAndRow($i + 1, $row, (string) ($student[$key] ?? ''), PHPExcel_Cell_DataType::TYPE_STRING);
            }
        }

        $sheet->getStyle('A' . $headerRow . ':' . $lastLetter . $row)->getBorders()->getAllBorders()->setBorderStyle(PHPExcel_Style_Border::BORDER_THIN);
        for ($i = 0; $i <= count($keys); $i++) {
            $sheet->getColumnDimension(PHPExcel_Cell::stringFromColumnIndex($i))->setAutoSize(true);
        }
        $sheet->freezePane('A' . ($headerRow + 1));
        $sheet->getPageSetup()
            ->setOrientation(PHPExcel_Worksheet_PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PHPExcel_Worksheet_PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);

        return $workbook;
    }

    private function pdfHtml(array $report): string
    {
        $e = static function ($value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        };

        $thead = '<th>Sl</th>';
        foreach ($report['columns'] as $label) {
            $thead .= '<th>' . $e($label) . '</th>';
        }

        $tbody = '';
        foreach ($report['rows'] as $index => $student) {
            $tbody .= '<tr><td>' . ($index + 1) . '</td>';
            foreach (array_keys($report['columns']) as $key) {
                $tbody .= '<td>' . $e($student[$key] ?? '') . '</td>';
            }
            $tbody .= '</tr>';
        }
        if ($tbody === '') {
            $tbody = '<tr><td colspan="' . (count($report['columns']) + 1) . '" style="text-align:center">No students</td></tr>';
        }

        return '<html><head><meta charset="UTF-8"><style>
            @page{margin:18px 18px 24px}
            body{font-family:"DejaVu Sans",sans-serif;font-size:8px;color:#222}
            h1{font-size:13px;margin:0;text-align:center} h2{font-size:10px;margin:2px 0;text-align:center}
            .filters{font-size:8px;font-style:italic;text-align:center;margin:0 0 6px;color:#555}
            table{width:100%;border-collapse:collapse} thead{display:table-header-group}
            th,td{border:1px solid #bbb;padding:3px 4px;text-align:left;vertical-align:top}
            th{background:#ddebf7} tr{page-break-inside:avoid}
            </style></head><body>
            <h1>' . $e($report['school_name']) . '</h1>
            <h2>' . $e($report['title']) . '</h2>
            <div class="filters">' . $e($report['filter_text']) . '</div>
            <table><thead><tr>' . $thead . '</tr></thead><tbody>' . $tbody . '</tbody></table></body></html>';
    }

    private function renderPdf(string $html, string $orientation): string
    {
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
