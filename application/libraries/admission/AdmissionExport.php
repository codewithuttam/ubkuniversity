<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionApplicationService.php';

/**
 * Streams a simple table (title + headers + rows) as .xlsx (vendored
 * PHPExcel) or .pdf (dompdf, A4 landscape) and exits. Used by the
 * shortlist, merit list and exam exports.
 */
final class AdmissionExport
{
    public static function stream(string $format, string $file, string $school, string $title, array $headers, array $rows): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if ($format === 'xlsx') {
            self::xlsx($file . '.xlsx', $school, $title, $headers, $rows);
        }
        self::pdf($file . '.pdf', $school, $title, $headers, $rows);
    }

    private static function xlsx(string $file, string $school, string $title, array $headers, array $rows): void
    {
        // The vendored PHPExcel raises PHP 8 deprecation notices; keep them
        // (and any stray output) out of the file and the headers.
        $level = error_reporting(error_reporting() & ~E_DEPRECATED & ~E_USER_DEPRECATED);
        ob_start();
        $tmp = tempnam(sys_get_temp_dir(), 'adm');
        try {
            get_instance()->load->library('PHPExcel');
            $book = new PHPExcel();
            $sheet = $book->getActiveSheet();
            $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $title), 0, 31));
            $last = PHPExcel_Cell::stringFromColumnIndex(count($headers) - 1);
            $sheet->setCellValue('A1', $school);
            $sheet->setCellValueExplicit('A2', $title . ' (generated ' . date('d-m-Y H:i') . ')', PHPExcel_Cell_DataType::TYPE_STRING);
            $sheet->mergeCells("A1:{$last}1");
            $sheet->mergeCells("A2:{$last}2");
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $sheet->fromArray($headers, null, 'A4');
            $sheet->getStyle("A4:{$last}4")->getFont()->setBold(true);
            $sheet->getStyle("A4:{$last}4")->getFill()->setFillType(PHPExcel_Style_Fill::FILL_SOLID)->getStartColor()->setARGB('FFEFEFEF');
            $rowNo = 5;
            foreach ($rows as $row) {
                foreach (array_values($row) as $col => $value) {
                    // Explicit types: text such as "=..." is never read as a formula.
                    $sheet->setCellValueExplicitByColumnAndRow($col, $rowNo, (string) ($value ?? ''), is_int($value) || is_float($value) ? PHPExcel_Cell_DataType::TYPE_NUMERIC : PHPExcel_Cell_DataType::TYPE_STRING);
                }
                $rowNo++;
            }
            foreach (range(0, count($headers) - 1) as $col) {
                $sheet->getColumnDimension(PHPExcel_Cell::stringFromColumnIndex($col))->setAutoSize(true);
            }
            PHPExcel_IOFactory::createWriter($book, 'Excel2007')->save($tmp);
        } finally {
            ob_end_clean();
            error_reporting($level);
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
        @unlink($tmp);
        exit;
    }

    private static function pdf(string $file, string $school, string $title, array $headers, array $rows): void
    {
        $e = static fn ($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
        $thead = implode('', array_map(static fn ($h) => '<th>' . $e($h) . '</th>', $headers));
        $tbody = '';
        foreach ($rows as $row) {
            $tbody .= '<tr>' . implode('', array_map(static fn ($v) => '<td>' . $e($v) . '</td>', $row)) . '</tr>';
        }
        if ($tbody === '') {
            $tbody = '<tr><td colspan="' . count($headers) . '" style="text-align:center">No records</td></tr>';
        }
        $html = '<html><head><meta charset="UTF-8"><style>
            body{font-family:"DejaVu Sans",sans-serif;font-size:8px;color:#222}
            h1{font-size:13px;margin:0} h2{font-size:10px;margin:2px 0 8px;color:#1565c0}
            table{width:100%;border-collapse:collapse} th,td{border:1px solid #bbb;padding:3px 4px;text-align:left;vertical-align:top}
            th{background:#eef2f8}
            </style></head><body><h1>' . $e($school) . '</h1><h2>' . $e($title) . ' &middot; ' . count($rows) . ' &middot; ' . date('d-m-Y H:i') . '</h2>
            <table><thead><tr>' . $thead . '</tr></thead><tbody>' . $tbody . '</tbody></table></body></html>';
        $pdf = (new AdmissionApplicationService())->renderPdf($html, 'landscape');
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }
}
