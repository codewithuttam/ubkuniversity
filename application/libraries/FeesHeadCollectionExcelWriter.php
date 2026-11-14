<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Streams the "Complete Fees Collection (With Head)" report (output of
 * FeesHeadCollectionReportService::build(), so the sheet has exactly the
 * columns of the JSON) as an .xlsx laid out like the school's bank
 * statement sheet:
 *
 *   row 4  "As per bank statement collection" | period                 | Group Total
 *   row 5                                     | PRIMARY  | SECONDRY .. | (group code row)
 *   row 6  Sl Date Receipt Name Class Mode Amt| head labels ...        | group names
 *
 * Fee group names come from Fees Master, so they are whatever the school
 * named them. Head and group-total columns are coloured per group. Sheet 2
 * holds the group and payment-mode summary.
 */
class FeesHeadCollectionExcelWriter
{
    private const GROUP_FILLS = ['FFDDEBF7', 'FFFCE4D6', 'FFE2EFDA', 'FFFFF2CC', 'FFEDE1F5', 'FFD9E1F2'];
    private const TOTAL_FILL = 'FFEFEFEF';
    private const LEFT_FILL = 'FFC6E0B4';
    private const MONEY_FORMAT = '#,##0.00';
    private const HEADER_TOP = 4;

    /** @var array<int,array{label:string,width:int,field:string}> */
    private const LEFT_COLUMNS = [
        ['label' => 'Sl', 'width' => 5, 'field' => 'sl'],
        ['label' => 'Date', 'width' => 11, 'field' => 'date'],
        ['label' => 'Receipt No', 'width' => 16, 'field' => 'receipt_no'],
        ['label' => 'Name of the Student', 'width' => 26, 'field' => 'student_name'],
        ['label' => 'Class', 'width' => 12, 'field' => 'class'],
        ['label' => 'Mode', 'width' => 9, 'field' => 'payment_mode'],
        ['label' => 'Amount', 'width' => 12, 'field' => 'amount'],
    ];

    public function __construct()
    {
        $ci = &get_instance();
        $ci->load->library('PHPExcel');
        $ci->load->library('PhpExcelOutputGuard');
    }

    /**
     * @param array<string,mixed> $report
     */
    public function stream(array $report): void
    {
        $fileName = 'fees-collection-with-head-' . $report['period']['from_date'] . '-to-' . $report['period']['to_date'] . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        PhpExcelOutputGuard::run(function () use ($report) {
            $writer = PHPExcel_IOFactory::createWriter($this->buildWorkbook($report), 'Excel2007');
            $writer->save('php://output');
        });

        exit;
    }

    /**
     * @param array<string,mixed> $report
     */
    private function buildWorkbook(array $report): PHPExcel
    {
        $workbook = new PHPExcel();
        $sheet = $workbook->getActiveSheet();
        $sheet->setTitle('Collection With Head');

        $fills = $this->groupFills($report['groups']);
        $leftCount = count(self::LEFT_COLUMNS);
        $headCount = count($report['columns']);
        $groupCount = count($report['groups']);
        $lastIndex = $leftCount + $headCount + $groupCount - 1;
        $lastLetter = $this->col($lastIndex);

        $this->writeTitle($sheet, $report, $lastLetter);
        $this->writeHeaders($sheet, $report, $fills, $leftCount, $headCount, $groupCount);
        $lastDataRow = $this->writeRows($sheet, $report, $leftCount);
        $this->writeTotals($sheet, $report, $leftCount, $lastDataRow + 1, $lastLetter);

        $leafRow = self::HEADER_TOP + 2;
        $sheet->getStyle('A' . self::HEADER_TOP . ':' . $lastLetter . ($lastDataRow + 1))
            ->getBorders()->getAllBorders()->setBorderStyle(PHPExcel_Style_Border::BORDER_THIN);
        if ($lastDataRow > $leafRow) {
            $sheet->getStyle($this->col($leftCount - 1) . ($leafRow + 1) . ':' . $lastLetter . ($lastDataRow + 1))
                ->getNumberFormat()->setFormatCode(self::MONEY_FORMAT);
        }

        foreach (self::LEFT_COLUMNS as $index => $column) {
            $sheet->getColumnDimension($this->col($index))->setWidth($column['width']);
        }
        for ($index = $leftCount; $index <= $lastIndex; $index++) {
            $sheet->getColumnDimension($this->col($index))->setWidth(12);
        }
        $sheet->getRowDimension($leafRow)->setRowHeight(48);
        $sheet->freezePane($this->col(4) . ($leafRow + 1));

        $sheet->getPageSetup()
            ->setOrientation(PHPExcel_Worksheet_PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PHPExcel_Worksheet_PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(self::HEADER_TOP, $leafRow);

        $this->writeSummarySheet($workbook, $report, $fills);
        $workbook->setActiveSheetIndex(0);

        return $workbook;
    }

    private function writeTitle(PHPExcel_Worksheet $sheet, array $report, string $lastLetter): void
    {
        $sheet->setCellValue('A1', (string) $report['school_name']);
        $sheet->mergeCells('A1:' . $lastLetter . '1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $sheet->setCellValue('A2', 'Complete Fees Collection (With Head) - ' . $this->periodLabel($report['period'], true));
        $sheet->mergeCells('A2:' . $lastLetter . '2');
        $sheet->getStyle('A2')->getFont()->setBold(true);

        $sheet->getStyle('A1:A2')->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
    }

    /**
     * @param array<string,string> $fills group key => ARGB
     */
    private function writeHeaders(PHPExcel_Worksheet $sheet, array $report, array $fills, int $leftCount, int $headCount, int $groupCount): void
    {
        $groupRow = self::HEADER_TOP;
        $nameRow = $groupRow + 1;
        $leafRow = $groupRow + 2;
        $lastLetter = $this->col($leftCount + $headCount + $groupCount - 1);

        // Left block: one title, labels on the leaf row.
        $sheet->setCellValue('A' . $groupRow, 'As per bank statement collection');
        $sheet->mergeCells('A' . $groupRow . ':' . $this->col($leftCount - 1) . $nameRow);
        foreach (self::LEFT_COLUMNS as $index => $column) {
            $sheet->setCellValue($this->col($index) . $leafRow, $column['label']);
        }
        $this->fill($sheet, 'A' . $leafRow . ':' . $this->col($leftCount - 1) . $leafRow, self::LEFT_FILL);

        // Head block: period over all heads, then each group's name over its heads.
        if ($headCount > 0) {
            $this->mergedLabel($sheet, $leftCount, $leftCount + $headCount - 1, $groupRow, $this->periodLabel($report['period'], false));

            $runStart = $leftCount;
            foreach ($report['columns'] as $offset => $column) {
                $index = $leftCount + $offset;
                $letter = $this->col($index);
                $sheet->setCellValue($letter . $leafRow, strtoupper($column['label']));
                $this->fill($sheet, $letter . $nameRow . ':' . $letter . $leafRow, $fills[$column['group_key']]);

                $next = $report['columns'][$offset + 1] ?? null;
                if ($next === null || $next['group_key'] !== $column['group_key']) {
                    $this->mergedLabel($sheet, $runStart, $index, $nameRow, $column['group_name']);
                    $runStart = $index + 1;
                }
            }
        }

        // Group total block.
        if ($groupCount > 0) {
            $first = $leftCount + $headCount;
            $this->mergedLabel($sheet, $first, $first + $groupCount - 1, $groupRow, 'Group Total');
            foreach ($report['groups'] as $offset => $group) {
                $letter = $this->col($first + $offset);
                $sheet->setCellValue($letter . $leafRow, $group['name']);
                $sheet->mergeCells($letter . $nameRow . ':' . $letter . $leafRow);
                $this->fill($sheet, $letter . $nameRow . ':' . $letter . $leafRow, $fills[$group['key']]);
            }
        }

        $range = 'A' . $groupRow . ':' . $lastLetter . $leafRow;
        $sheet->getStyle($range)->getFont()->setBold(true);
        $sheet->getStyle($range)->getAlignment()
            ->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER)
            ->setVertical(PHPExcel_Style_Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
        $sheet->getStyle('A' . $groupRow . ':' . $lastLetter . $nameRow)->getFont()->setSize(12);
    }

    private function mergedLabel(PHPExcel_Worksheet $sheet, int $fromIndex, int $toIndex, int $row, string $label): void
    {
        $sheet->setCellValue($this->col($fromIndex) . $row, $label);
        if ($toIndex > $fromIndex) {
            $sheet->mergeCells($this->col($fromIndex) . $row . ':' . $this->col($toIndex) . $row);
        }
    }

    private function writeRows(PHPExcel_Worksheet $sheet, array $report, int $leftCount): int
    {
        $row = self::HEADER_TOP + 2;
        foreach ($report['rows'] as $data) {
            $row++;
            foreach (self::LEFT_COLUMNS as $index => $column) {
                $value = $data[$column['field']];
                if ($column['field'] === 'date') {
                    $value = date('d/m/Y', strtotime((string) $value));
                } elseif ($column['field'] === 'class') {
                    $value = trim($data['class'] . ($data['section'] !== '' ? ' - ' . $data['section'] : ''));
                }

                if (is_float($value) || is_int($value)) {
                    $sheet->setCellValue($this->col($index) . $row, $value);
                } else {
                    $sheet->setCellValueExplicit($this->col($index) . $row, (string) $value, PHPExcel_Cell_DataType::TYPE_STRING);
                }
            }

            $index = $leftCount;
            foreach ($report['columns'] as $column) {
                $sheet->setCellValue($this->col($index++) . $row, $data['heads'][$column['key']] ?? 0);
            }
            foreach ($report['groups'] as $group) {
                $sheet->setCellValue($this->col($index++) . $row, $data['groups'][$group['key']] ?? 0);
            }
            $sheet->getStyle($this->col($leftCount + count($report['columns'])) . $row . ':' . $this->col($index - 1) . $row)
                ->getFont()->setBold(true);
        }

        return $row;
    }

    private function writeTotals(PHPExcel_Worksheet $sheet, array $report, int $leftCount, int $row, string $lastLetter): void
    {
        $sheet->setCellValue('A' . $row, 'Total (' . $report['totals']['receipts'] . ' receipts)');
        $sheet->mergeCells('A' . $row . ':' . $this->col($leftCount - 2) . $row);
        $sheet->setCellValue($this->col($leftCount - 1) . $row, $report['totals']['amount']);

        $index = $leftCount;
        foreach ($report['columns'] as $column) {
            $sheet->setCellValue($this->col($index++) . $row, $column['total']);
        }
        foreach ($report['groups'] as $group) {
            $sheet->setCellValue($this->col($index++) . $row, $group['total']);
        }

        $sheet->getStyle('A' . $row . ':' . $lastLetter . $row)->getFont()->setBold(true);
        $this->fill($sheet, 'A' . $row . ':' . $lastLetter . $row, self::TOTAL_FILL);
    }

    /**
     * @param array<string,string> $fills group key => ARGB
     */
    private function writeSummarySheet(PHPExcel $workbook, array $report, array $fills): void
    {
        $sheet = $workbook->createSheet();
        $sheet->setTitle('Group Summary');

        $sheet->setCellValue('A1', (string) $report['school_name']);
        $sheet->setCellValue('A2', 'Fee group summary - ' . $this->periodLabel($report['period'], true));
        $sheet->getStyle('A1:A2')->getFont()->setBold(true);

        $row = 4;
        $sheet->setCellValue('A' . $row, 'Fee Group');
        $sheet->setCellValue('B' . $row, 'Heads');
        $sheet->setCellValue('C' . $row, 'Total');
        $sheet->getStyle('A' . $row . ':C' . $row)->getFont()->setBold(true);

        foreach ($report['groups'] as $group) {
            $row++;
            $heads = [];
            foreach ($report['columns'] as $column) {
                if ($column['group_key'] === $group['key']) {
                    $heads[] = $column['label'];
                }
            }
            $sheet->setCellValue('A' . $row, $group['name']);
            $sheet->setCellValue('B' . $row, implode(', ', $heads));
            $sheet->setCellValue('C' . $row, $group['total']);
            $this->fill($sheet, 'A' . $row, $fills[$group['key']]);
        }
        $row++;
        $sheet->setCellValue('A' . $row, 'Total');
        $sheet->setCellValue('C' . $row, $report['totals']['amount']);
        $sheet->getStyle('A' . $row . ':C' . $row)->getFont()->setBold(true);
        $sheet->getStyle('A4:C' . $row)->getBorders()->getAllBorders()->setBorderStyle(PHPExcel_Style_Border::BORDER_THIN);
        $sheet->getStyle('C5:C' . $row)->getNumberFormat()->setFormatCode(self::MONEY_FORMAT);
        $sheet->getStyle('B5:B' . $row)->getAlignment()->setWrapText(true);

        $row += 2;
        $modeStart = $row;
        $sheet->setCellValue('A' . $row, 'Payment Mode');
        $sheet->setCellValue('C' . $row, 'Total');
        $sheet->getStyle('A' . $row . ':C' . $row)->getFont()->setBold(true);
        foreach ($report['totals']['payment_mode'] as $mode) {
            $row++;
            $sheet->setCellValue('A' . $row, $mode['payment_mode']);
            $sheet->setCellValue('C' . $row, $mode['total']);
        }
        $sheet->getStyle('A' . $modeStart . ':C' . $row)->getBorders()->getAllBorders()->setBorderStyle(PHPExcel_Style_Border::BORDER_THIN);
        $sheet->getStyle('C' . $modeStart . ':C' . $row)->getNumberFormat()->setFormatCode(self::MONEY_FORMAT);

        $sheet->getColumnDimension('A')->setWidth(24);
        $sheet->getColumnDimension('B')->setWidth(70);
        $sheet->getColumnDimension('C')->setWidth(16);
    }

    /**
     * @return array<string,string> group key => ARGB fill
     */
    private function groupFills(array $groups): array
    {
        $fills = [];
        foreach (array_values($groups) as $i => $group) {
            $fills[$group['key']] = self::GROUP_FILLS[$i % count(self::GROUP_FILLS)];
        }

        return $fills;
    }

    /**
     * "May-26" for a single calendar month, else "01/05/2026 to 31/05/2026".
     */
    private function periodLabel(array $period, bool $long): string
    {
        $from = strtotime($period['from_date']);
        $to = strtotime($period['to_date']);
        $wholeMonth = date('Y-m', $from) === date('Y-m', $to) && date('j', $from) === '1' && date('t', $to) === date('j', $to);

        if ($wholeMonth) {
            return $long ? date('F Y', $from) : date('M-y', $from);
        }

        return date('d/m/Y', $from) . ' to ' . date('d/m/Y', $to);
    }

    private function fill(PHPExcel_Worksheet $sheet, string $range, string $argb): void
    {
        $sheet->getStyle($range)->getFill()->setFillType(PHPExcel_Style_Fill::FILL_SOLID)->getStartColor()->setARGB($argb);
    }

    private function col(int $index): string
    {
        return PHPExcel_Cell::stringFromColumnIndex($index);
    }
}
