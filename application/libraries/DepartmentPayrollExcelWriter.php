<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Streams the department payroll register (same data
 * DepartmentPayrollReportService::build() returns, so the columns here are
 * exactly the columns in the JSON/print views) as a .xlsx download using
 * the vendored PHPExcel library (application/libraries/PHPExcel.php).
 */
class DepartmentPayrollExcelWriter
{
    private const HEADER_FILL = 'FFEFEFEF';

    public function __construct()
    {
        $ci = &get_instance();
        $ci->load->library('PHPExcel');
    }

    /**
     * Writes the workbook straight to the response and terminates the
     * request, matching how this codebase streams binary downloads.
     *
     * @param array<string,mixed> $report output of DepartmentPayrollReportService::build()
     */
    public function stream(array $report): void
    {
        $workbook = $this->buildWorkbook($report);

        $fileName = 'department-payroll-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $report['department']['name'])
            . '-' . $report['period']['year'] . '-' . str_pad((string) $report['period']['month'], 2, '0', STR_PAD_LEFT)
            . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        $writer = PHPExcel_IOFactory::createWriter($workbook, 'Excel2007');
        $writer->save('php://output');
        exit;
    }

    /**
     * @param array<string,mixed> $report
     */
    private function buildWorkbook(array $report): PHPExcel
    {
        $columns = $this->buildColumnPlan($report);

        $workbook = new PHPExcel();
        $sheet = $workbook->getActiveSheet();
        $sheet->setTitle('Department Payroll');

        $lastColLetter = PHPExcel_Cell::stringFromColumnIndex(count($columns) - 1);

        $row = $this->writeTitleBlock($sheet, $report, $lastColLetter);
        $row = $this->writeColumnHeaders($sheet, $columns, $row);
        $row = $this->writeDataRows($sheet, $columns, $report['staff'], $row);
        $this->writeTotalsRow($sheet, $columns, $report['department_total'], $row, count($report['staff']));

        foreach (range('A', $lastColLetter) as $colLetter) {
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        $sheet->getPageSetup()
            ->setOrientation(PHPExcel_Worksheet_PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PHPExcel_Worksheet_PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(5, 6);

        return $workbook;
    }

    /**
     * Flat, ordered list of leaf columns - built from the report's own
     * dynamic metadata, so a newly configured leave type/allowance/
     * deduction adds a column automatically.
     *
     * @param array<string,mixed> $report
     * @return array<int,array<string,mixed>>
     */
    private function buildColumnPlan(array $report): array
    {
        $columns = [
            ['group' => 'Staff Information', 'label' => 'Sl', 'field' => 'sl'],
            ['group' => 'Staff Information', 'label' => 'Name of Staff', 'field' => 'full_name'],
            ['group' => 'Staff Information', 'label' => 'Designation', 'field' => 'designation'],
            ['group' => 'Attendance', 'label' => 'TWD', 'field' => 'twd']
        ];

        foreach ($report['leave_types'] as $leaveType) {
            $columns[] = ['group' => 'Attendance', 'label' => $leaveType['short_code'], 'field' => 'leave', 'id' => $leaveType['id']];
        }
        $columns[] = ['group' => 'Attendance', 'label' => 'LOP', 'field' => 'lop'];
        $columns[] = ['group' => 'Attendance', 'label' => 'PMD', 'field' => 'pmd'];

        foreach ($report['allowances'] as $allowance) {
            $columns[] = ['group' => 'Earnings', 'label' => $allowance['short_code'], 'field' => 'earnings', 'id' => $allowance['id']];
        }
        $columns[] = ['group' => 'Earnings', 'label' => 'Gross Salary', 'field' => 'gross_salary'];
        $columns[] = ['group' => 'Earnings', 'label' => 'Total Earning', 'field' => 'total_earnings'];

        foreach ($report['deductions'] as $deduction) {
            $columns[] = ['group' => 'Deductions', 'label' => $deduction['short_code'], 'field' => 'deductions', 'id' => $deduction['id']];
        }
        $columns[] = ['group' => 'Deductions', 'label' => 'Absent', 'field' => 'Total_absent_dedection'];
        $columns[] = ['group' => 'Deductions', 'label' => 'Penalty', 'field' => 'Total_penalty_dedection'];
        $columns[] = ['group' => 'Deductions', 'label' => 'Unpaid Lv.', 'field' => 'Total_unpaid_leave_dedection'];
        $columns[] = ['group' => 'Deductions', 'label' => 'Total Deduction', 'field' => 'total_deduction'];

        $columns[] = ['group' => 'Final', 'label' => 'Net Salary', 'field' => 'net_salary'];
        $columns[] = ['group' => 'Final', 'label' => 'Status', 'field' => 'status'];
        $columns[] = ['group' => 'Final', 'label' => 'Payslip ID', 'field' => 'payslip_id'];

        return $columns;
    }

    /**
     * @param array<string,mixed> $report
     */
    private function writeTitleBlock(PHPExcel_Worksheet $sheet, array $report, string $lastColLetter): int
    {
        $sheet->setCellValue('A1', (string) $report['school_name']);
        $sheet->mergeCells('A1:' . $lastColLetter . '1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);

        $subtitle = 'Department Payroll Sheet - Department: ' . $report['department']['name']
            . ' - For the month of ' . $report['period']['month_name'] . ' - ' . $report['period']['year'];
        $sheet->setCellValue('A2', $subtitle);
        $sheet->mergeCells('A2:' . $lastColLetter . '2');
        $sheet->getStyle('A2')->getFont()->setBold(true);
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);

        return 4;
    }

    /**
     * @param array<int,array<string,mixed>> $columns
     */
    private function writeColumnHeaders(PHPExcel_Worksheet $sheet, array $columns, int $groupRow): int
    {
        $leafRow = $groupRow + 1;
        $currentGroup = null;
        $groupStartIndex = 0;

        foreach ($columns as $index => $column) {
            $colLetter = PHPExcel_Cell::stringFromColumnIndex($index);
            $sheet->setCellValue($colLetter . $leafRow, $column['label']);

            if ($column['group'] !== $currentGroup) {
                if ($currentGroup !== null) {
                    $this->writeGroupHeader($sheet, $columns, $groupStartIndex, $index - 1, $currentGroup, $groupRow);
                }
                $currentGroup = $column['group'];
                $groupStartIndex = $index;
            }
        }
        $this->writeGroupHeader($sheet, $columns, $groupStartIndex, count($columns) - 1, $currentGroup, $groupRow);

        $headerRange = 'A' . $groupRow . ':' . PHPExcel_Cell::stringFromColumnIndex(count($columns) - 1) . $leafRow;
        $sheet->getStyle($headerRange)->getFont()->setBold(true);
        $sheet->getStyle($headerRange)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle($headerRange)->getFill()->setFillType(PHPExcel_Style_Fill::FILL_SOLID)->getStartColor()->setARGB(self::HEADER_FILL);
        $sheet->getStyle($headerRange)->getBorders()->getAllBorders()->setBorderStyle(PHPExcel_Style_Border::BORDER_THIN);

        return $leafRow + 1;
    }

    /**
     * @param array<int,array<string,mixed>> $columns
     */
    private function writeGroupHeader(PHPExcel_Worksheet $sheet, array $columns, int $fromIndex, int $toIndex, string $label, int $groupRow): void
    {
        $fromLetter = PHPExcel_Cell::stringFromColumnIndex($fromIndex);
        $toLetter = PHPExcel_Cell::stringFromColumnIndex($toIndex);
        $sheet->setCellValue($fromLetter . $groupRow, $label);

        if ($toIndex > $fromIndex) {
            $sheet->mergeCells($fromLetter . $groupRow . ':' . $toLetter . $groupRow);
        }
    }

    /**
     * @param array<int,array<string,mixed>> $columns
     * @param array<int,array<string,mixed>> $staffRows
     */
    private function writeDataRows(PHPExcel_Worksheet $sheet, array $columns, array $staffRows, int $startRow): int
    {
        $row = $startRow;
        foreach ($staffRows as $index => $staff) {
            foreach ($columns as $colIndex => $column) {
                $colLetter = PHPExcel_Cell::stringFromColumnIndex($colIndex);
                $sheet->setCellValue($colLetter . $row, $this->staffCellValue($column, $staff, $index + 1));
            }
            $row++;
        }

        $lastColLetter = PHPExcel_Cell::stringFromColumnIndex(count($columns) - 1);
        $sheet->getStyle('A' . $startRow . ':' . $lastColLetter . ($row - 1))->getBorders()->getAllBorders()->setBorderStyle(PHPExcel_Style_Border::BORDER_THIN);

        return $row;
    }

    /**
     * @param array<string,mixed> $column
     * @param array<string,mixed> $staff
     */
    private function staffCellValue(array $column, array $staff, int $serial)
    {
        switch ($column['field']) {
            case 'sl':
                return $serial;
            case 'leave':
                return ((array) $staff['leave'])[$column['id']] ?? 0;
            case 'lop':
                return $staff['attendance']['lop'];
            case 'pmd':
                return $staff['attendance']['pmd'];
            case 'twd':
                return $staff['attendance']['total_working_days'];
            case 'earnings':
                return ((array) $staff['earnings'])[$column['id']] ?? 0;
            case 'deductions':
                return ((array) $staff['deductions'])[$column['id']] ?? 0;
            default:
                return $staff[$column['field']] ?? '';
        }
    }

    /**
     * @param array<int,array<string,mixed>> $columns
     * @param array<string,mixed> $totals department_total block
     */
    private function writeTotalsRow(PHPExcel_Worksheet $sheet, array $columns, array $totals, int $row, int $staffCount): void
    {
        $sheet->setCellValue('A' . $row, 'Department Total (' . $staffCount . ' Staff)');
        $sheet->mergeCells('A' . $row . ':C' . $row);

        foreach ($columns as $colIndex => $column) {
            if (in_array($column['field'], ['sl', 'full_name', 'designation'], true)) {
                continue;
            }
            $colLetter = PHPExcel_Cell::stringFromColumnIndex($colIndex);
            $sheet->setCellValue($colLetter . $row, $this->totalsCellValue($column, $totals));
        }

        $lastColLetter = PHPExcel_Cell::stringFromColumnIndex(count($columns) - 1);
        $range = 'A' . $row . ':' . $lastColLetter . $row;
        $sheet->getStyle($range)->getFont()->setBold(true);
        $sheet->getStyle($range)->getFill()->setFillType(PHPExcel_Style_Fill::FILL_SOLID)->getStartColor()->setARGB(self::HEADER_FILL);
        $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(PHPExcel_Style_Border::BORDER_THIN);
    }

    /**
     * @param array<string,mixed> $column
     * @param array<string,mixed> $totals
     */
    private function totalsCellValue(array $column, array $totals)
    {
        switch ($column['field']) {
            case 'twd':
                return $totals['attendance']['total_working_days'];
            case 'leave':
                return ((array) $totals['leave'])[$column['id']] ?? 0;
            case 'lop':
                return $totals['attendance']['lop'];
            case 'pmd':
                return $totals['attendance']['pmd'];
            case 'earnings':
                return ((array) $totals['earnings'])[$column['id']] ?? 0;
            case 'gross_salary':
                return '';
            case 'total_earnings':
                return ((array) $totals['earnings'])['total'] ?? 0;
            case 'deductions':
                return ((array) $totals['deductions'])[$column['id']] ?? 0;
            case 'total_deduction':
                return ((array) $totals['deductions'])['total'] ?? 0;
            case 'net_salary':
                return $totals['net_salary'];
            case 'status':
            case 'payslip_id':
                return '';
            default:
                return $totals[$column['field']] ?? '';
        }
    }
}
