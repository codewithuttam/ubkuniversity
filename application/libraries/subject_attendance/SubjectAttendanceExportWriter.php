<?php

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Streams a table from SubjectAttendanceExportBuilder as .xlsx (PHPExcel)
 * or .pdf (Dompdf). Both get the same header block: school name, report
 * title, range / filters, generated time, and the status legend.
 * Highlighted rows (attendance shortage) are shaded red.
 */
class SubjectAttendanceExportWriter
{
    public const FORMATS = ['xlsx', 'pdf'];

    private const HEADER_FILL = 'FFDDEBF7';
    private const SHORT_FILL = 'FFFCE4E4';

    public function __construct()
    {
        $ci = &get_instance();
        $ci->load->library('PHPExcel');
        $ci->load->library('PhpExcelOutputGuard');
    }

    /**
     * @param array<string,mixed> $table SubjectAttendanceExportBuilder::build() output
     */
    public function stream(array $table, string $schoolName, string $format): void
    {
        if ($format === 'pdf') {
            $pdf = $this->renderPdf($table, $schoolName);
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $table['file_name'] . '.pdf"');
            header('Cache-Control: private, no-store');
            header('Content-Length: ' . strlen($pdf));
            echo $pdf;
            exit;
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $table['file_name'] . '.xlsx"');
        header('Cache-Control: max-age=0');
        PhpExcelOutputGuard::run(function () use ($table, $schoolName) {
            PHPExcel_IOFactory::createWriter($this->buildWorkbook($table, $schoolName), 'Excel2007')
                ->save('php://output');
        });
        exit;
    }

    /**
     * @param array<string,mixed> $table
     */
    public function buildWorkbook(array $table, string $schoolName): PHPExcel
    {
        $workbook = new PHPExcel();
        $sheet = $workbook->getActiveSheet();
        $sheet->setTitle('Attendance');
        $columnCount = count($table['columns']);
        $last = PHPExcel_Cell::stringFromColumnIndex(max(0, $columnCount - 1));

        $header = [
            $schoolName,
            $table['title'],
            $table['subtitle'],
            'Generated on ' . date('d-m-Y h:i A') . ($table['legend'] !== '' ? ' | ' . $table['legend'] : ''),
        ];
        foreach ($header as $index => $text) {
            $row = $index + 1;
            $sheet->setCellValue('A' . $row, $text);
            $sheet->mergeCells('A' . $row . ':' . $last . $row);
        }
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle('A3:A4')->getFont()->setItalic(true)->setSize(9);
        $sheet->getStyle('A1:A4')->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);

        $headerRow = 6;
        foreach ($table['columns'] as $index => $label) {
            $sheet->setCellValueByColumnAndRow($index, $headerRow, (string) $label);
        }
        $headerRange = 'A' . $headerRow . ':' . $last . $headerRow;
        $sheet->getStyle($headerRange)->getFont()->setBold(true);
        $sheet->getStyle($headerRange)->getAlignment()->setWrapText(true)
            ->setVertical(PHPExcel_Style_Alignment::VERTICAL_CENTER);
        $this->fill($sheet, $headerRange, self::HEADER_FILL);

        $row = $headerRow;
        $highlight = array_flip($table['highlight']);
        foreach ($table['rows'] as $index => $cells) {
            $row++;
            foreach (array_values($cells) as $column => $value) {
                if (is_int($value) || is_float($value)) {
                    $sheet->setCellValueByColumnAndRow($column, $row, $value);
                } else {
                    // Text cells keep leading zeros in roll / admission numbers.
                    $sheet->setCellValueExplicitByColumnAndRow(
                        $column,
                        $row,
                        (string) $value,
                        PHPExcel_Cell_DataType::TYPE_STRING
                    );
                }
            }
            if (isset($highlight[$index])) {
                $this->fill($sheet, 'A' . $row . ':' . $last . $row, self::SHORT_FILL);
            }
        }

        $sheet->getStyle('A' . $headerRow . ':' . $last . max($row, $headerRow))
            ->getBorders()->getAllBorders()->setBorderStyle(PHPExcel_Style_Border::BORDER_THIN);
        for ($column = 0; $column < $columnCount; $column++) {
            $sheet->getColumnDimension(PHPExcel_Cell::stringFromColumnIndex($column))->setAutoSize(true);
        }
        $sheet->freezePane('D' . ($headerRow + 1));
        $sheet->getPageSetup()
            ->setOrientation(PHPExcel_Worksheet_PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PHPExcel_Worksheet_PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);

        return $workbook;
    }

    /**
     * @param array<string,mixed> $table
     */
    public function pdfHtml(array $table, string $schoolName): string
    {
        $escape = static function ($value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        };
        $thead = '';
        foreach ($table['columns'] as $label) {
            $thead .= '<th>' . $escape($label) . '</th>';
        }
        $highlight = array_flip($table['highlight']);
        $tbody = '';
        foreach ($table['rows'] as $index => $cells) {
            $tbody .= isset($highlight[$index]) ? '<tr class="short">' : '<tr>';
            foreach ($cells as $cell) {
                $tbody .= '<td>' . $escape($cell) . '</td>';
            }
            $tbody .= '</tr>';
        }
        if ($tbody === '') {
            $tbody = '<tr><td colspan="' . count($table['columns']) . '" class="empty">No data</td></tr>';
        }
        $fontSize = count($table['columns']) > 18 ? 6 : (count($table['columns']) > 10 ? 7 : 8);

        return '<html><head><meta charset="UTF-8"><style>
            @page{margin:18px 18px 24px}
            body{font-family:"DejaVu Sans",sans-serif;font-size:' . $fontSize . 'px;color:#222}
            h1{font-size:13px;margin:0;text-align:center} h2{font-size:10px;margin:2px 0;text-align:center}
            .meta{font-size:8px;font-style:italic;text-align:center;margin:0 0 2px;color:#555}
            table{width:100%;border-collapse:collapse;margin-top:6px} thead{display:table-header-group}
            th,td{border:1px solid #bbb;padding:2px 3px;text-align:left;vertical-align:top}
            th{background:#ddebf7} tr{page-break-inside:avoid} tr.short td{background:#fce4e4}
            td.empty{text-align:center}
            </style></head><body>
            <h1>' . $escape($schoolName) . '</h1>
            <h2>' . $escape($table['title']) . '</h2>
            <div class="meta">' . $escape($table['subtitle']) . '</div>
            <div class="meta">Generated on ' . $escape(date('d-m-Y h:i A'))
            . ($table['legend'] !== '' ? ' | ' . $escape($table['legend']) : '') . '</div>
            <table><thead><tr>' . $thead . '</tr></thead><tbody>' . $tbody . '</tbody></table></body></html>';
    }

    /**
     * @param array<string,mixed> $table
     */
    private function renderPdf(array $table, string $schoolName): string
    {
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($this->pdfHtml($table, $schoolName), 'UTF-8');
        $dompdf->setPaper('A4', count($table['columns']) > 7 ? 'landscape' : 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    private function fill(PHPExcel_Worksheet $sheet, string $range, string $argb): void
    {
        $sheet->getStyle($range)->getFill()
            ->setFillType(PHPExcel_Style_Fill::FILL_SOLID)
            ->getStartColor()->setARGB($argb);
    }
}
