<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Builds and streams a single-sheet .xlsx export of every students table
 * column plus Class and Section, for this branch's currently active
 * students (student_session.current_status = 'Active') - optionally
 * restricted to one class (and, if also given, one section).
 *
 * Column list comes from StudentModel::getStudentFullExportColumns() (live
 * from the DB via list_fields) so the sheet never drifts from the students
 * table schema.
 *
 * Mirrors the Writer/Model split TransportBulkTemplateWriter uses for the
 * transport bulk-upload template
 * (application/libraries/TransportBulkTemplateWriter.php).
 */
class StudentFullDataExcelWriter
{
    /** @var object holder exposing StudentModel's public methods */
    private $studentModel;

    public function __construct($studentModel = null)
    {
        $ci = &get_instance();
        $ci->load->library('PHPExcel');
        $ci->load->library('PhpExcelOutputGuard');

        if ($studentModel === null) {
            $ci->load->model('StudentModel');
            $studentModel = $ci->StudentModel;
        }

        $this->studentModel = $studentModel;
    }

    /**
     * @param int|null $classID restricts the export to this class when given
     * @param int|null $sectionID restricts the export to this section when given (ignored without $classID)
     */
    public function stream($branchID, ?int $classID = null, ?int $sectionID = null): void
    {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="student-full-data.xlsx"');
        header('Cache-Control: max-age=0');

        PhpExcelOutputGuard::run(function () use ($branchID, $classID, $sectionID) {
            $workbook = $this->buildWorkbook($branchID, $classID, $sectionID);
            $writer = PHPExcel_IOFactory::createWriter($workbook, 'Excel2007');
            $writer->save('php://output');
        });

        exit;
    }

    private function buildWorkbook($branchID, ?int $classID, ?int $sectionID): PHPExcel
    {
        $headers = $this->studentModel->getStudentFullExportColumns();
        $students = $this->studentModel->getStudentsFullDataForExport($branchID, $classID, $sectionID);

        $workbook = new PHPExcel();
        $sheet = $workbook->getActiveSheet();
        $sheet->setTitle('Students');

        $this->writeSheet($sheet, $headers, $students);

        return $workbook;
    }

    /**
     * @param string[] $headers
     * @param array<int,array<string,mixed>> $students
     */
    private function writeSheet(PHPExcel_Worksheet $sheet, array $headers, array $students): void
    {
        foreach ($headers as $colIndex => $label) {
            $sheet->setCellValueByColumnAndRow($colIndex, 1, $label);
        }
        $lastColumn = PHPExcel_Cell::stringFromColumnIndex(count($headers) - 1);
        $sheet->getStyle('A1:' . $lastColumn . '1')->getFont()->setBold(true);

        foreach ($students as $rowIndex => $student) {
            $excelRow = $rowIndex + 2;
            foreach ($headers as $colIndex => $field) {
                $sheet->setCellValueByColumnAndRow($colIndex, $excelRow, $student[$field] ?? '');
            }
        }

        foreach (range(0, count($headers) - 1) as $colIndex) {
            $sheet->getColumnDimensionByColumn($colIndex)->setAutoSize(true);
        }
    }
}
