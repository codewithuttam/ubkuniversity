<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Builds and streams the dynamic, branch-specific Excel template for the
 * transport bulk upload: a fillable "Transport Assignment" sheet (one row
 * per existing student, with Route/Vehicle/Stop dropdowns) plus reference
 * sheets for Routes/Vehicles/Stops and an Instructions sheet, generated
 * fresh from the branch's own data every time - never hardcoded.
 *
 * The "Transport Assignment" sheet's columns come from
 * TransportBulkExcelColumns, the single source of truth shared with the
 * import side (TransportBulkUpload/TransportBulkAssignService) so export
 * and import can never disagree on column names or order.
 *
 * Follows the same Service-builds-data / Writer-streams-xlsx split as
 * DepartmentPayrollExcelWriter (application/libraries/DepartmentPayrollExcelWriter.php).
 */
class TransportBulkTemplateWriter
{
    /**
     * PHPExcel requires one PHPExcel_Cell_DataValidation clone per cell -
     * there is no "apply to a whole column" API - so the dropdown is only
     * wired up for the first N data rows of the main sheet. Documented on
     * the Instructions sheet.
     */
    private const MAX_DROPDOWN_ROWS = 500;

    /** @var object holder exposing TransportModel's public methods */
    private $transportModel;

    public function __construct($transportModel = null)
    {
        $ci = &get_instance();
        $ci->load->library('PHPExcel');
        $ci->load->library('PhpExcelOutputGuard');
        $ci->load->library('TransportBulkExcelColumns');

        if ($transportModel === null) {
            $ci->load->model('TransportModel');
            $transportModel = $ci->TransportModel;
        }

        $this->transportModel = $transportModel;
    }

    /**
     * @param int|null $classID restricts the exported roster to this class when given
     * @param int|null $sectionID restricts the exported roster to this section when given (ignored without $classID)
     */
    public function stream($branchID, ?int $classID = null, ?int $sectionID = null): void
    {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="transport-bulk-assignment-template.xlsx"');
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
        $routes = $this->transportModel->getRoutesForBranch($branchID);
        $vehicles = $this->transportModel->getVehiclesForBranch($branchID);
        $stops = $this->transportModel->getStopsWithRouteForBranch($branchID);
        $students = $this->transportModel->getStudentsForTransportBulkExport($branchID, $classID, $sectionID);

        $workbook = new PHPExcel();
        $workbook->removeSheetByIndex(0);

        $labels = TransportBulkExcelColumns::institutionLabels((int) $branchID);
        $this->writeAssignmentSheet($workbook, $students, $labels);
        $routeRowCount = $this->writeRoutesSheet($workbook, $routes);
        $vehicleRowCount = $this->writeVehiclesSheet($workbook, $vehicles);
        $stopRowCount = $this->writeStopsSheet($workbook, $stops);
        $this->writeInstructionsSheet($workbook, $labels);

        $this->applyDropdowns($workbook, $routeRowCount, $vehicleRowCount, $stopRowCount);

        $workbook->setActiveSheetIndex(0);

        return $workbook;
    }

    /**
     * Writes one row per existing student, columns and order defined once
     * by TransportBulkExcelColumns (shared with the import side). Identity
     * columns (student_id/first_name/last_name/Class/Section) are always
     * populated from the database; a student who already has a transport
     * assignment gets their current Route/Vehicle/Stop/Start Date/Transport
     * Fee pre-filled too, so this sheet doubles as an update form.
     *
     * @param array<int,array{id:int,first_name:string,last_name:string,class:?string,section:?string,route_title:?string,vehicle_no:?string,stop_name:?string,start_date:?string,transport_fee:?float}> $students
     */
    private function writeAssignmentSheet(PHPExcel $workbook, array $students, array $labels = array()): void
    {
        $sheet = $workbook->createSheet(0);
        $sheet->setTitle('Transport Assignment');

        $headers = TransportBulkExcelColumns::headers($labels);
        foreach ($headers as $index => $label) {
            $sheet->setCellValueByColumnAndRow($index, 1, $label);
        }
        $lastColumn = PHPExcel_Cell::stringFromColumnIndex(count($headers) - 1);
        $sheet->getStyle('A1:' . $lastColumn . '1')->getFont()->setBold(true);
        foreach (range('A', $lastColumn) as $colLetter) {
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        foreach ($students as $rowIndex => $student) {
            $excelRow = $rowIndex + 2;
            $sheet->setCellValueByColumnAndRow(0, $excelRow, (int) $student['id']);
            $sheet->setCellValueByColumnAndRow(1, $excelRow, $student['first_name']);
            $sheet->setCellValueByColumnAndRow(2, $excelRow, $student['last_name']);
            $sheet->setCellValueByColumnAndRow(3, $excelRow, $student['route_title'] ?? '');
            $sheet->setCellValueByColumnAndRow(4, $excelRow, $student['vehicle_no'] ?? '');
            $sheet->setCellValueByColumnAndRow(5, $excelRow, $student['stop_name'] ?? '');
            $sheet->setCellValueByColumnAndRow(6, $excelRow, $student['start_date'] ?? '');
            $sheet->setCellValueByColumnAndRow(7, $excelRow, $student['transport_fee'] ?? '');
            $sheet->setCellValueByColumnAndRow(8, $excelRow, $student['class'] ?? '');
            $sheet->setCellValueByColumnAndRow(9, $excelRow, $student['section'] ?? '');
        }
    }

    /**
     * @param array<int,array<string,mixed>> $routes
     */
    private function writeRoutesSheet(PHPExcel $workbook, array $routes): int
    {
        $sheet = $workbook->createSheet(1);
        $sheet->setTitle('Routes');
        $rows = array();
        foreach ($routes as $index => $route) {
            $rows[] = array('R' . str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT), $route['route_title']);
        }
        $this->writeSimpleTable($sheet, array('Route Code', 'Route Name'), $rows);
        return count($rows);
    }

    /**
     * @param array<int,array<string,mixed>> $vehicles
     */
    private function writeVehiclesSheet(PHPExcel $workbook, array $vehicles): int
    {
        $sheet = $workbook->createSheet(2);
        $sheet->setTitle('Vehicles');
        $rows = array_map(static function (array $vehicle): array {
            return array($vehicle['vehicle_no'], $vehicle['vehicle_model']);
        }, $vehicles);
        $this->writeSimpleTable($sheet, array('Vehicle No', 'Vehicle Name'), $rows);
        return count($rows);
    }

    /**
     * @param array<int,array<string,mixed>> $stops
     */
    private function writeStopsSheet(PHPExcel $workbook, array $stops): int
    {
        $sheet = $workbook->createSheet(3);
        $sheet->setTitle('Stops');
        $rows = array();
        foreach ($stops as $index => $stop) {
            $rows[] = array('S' . str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT), $stop['stop_name'], $stop['route_title']);
        }
        $this->writeSimpleTable($sheet, array('Stop Code', 'Stop Name', 'Route'), $rows);
        return count($rows);
    }

    private function writeInstructionsSheet(PHPExcel $workbook, array $labels = array()): void
    {
        $classLabel = $labels[TransportBulkExcelColumns::STUDENT_CLASS] ?? 'Class';
        $sectionLabel = $labels[TransportBulkExcelColumns::SECTION] ?? 'Section';
        $sheet = $workbook->createSheet(4);
        $sheet->setTitle('Instructions');

        $lines = array(
            'How to fill this template',
            '1. Each row is one existing student, exported for you. student_id, first_name, last_name, ' . $classLabel . ' and ' . $sectionLabel . ' are filled in automatically - do not change student_id, it is the only field used to identify the student on import. ' . $classLabel . ' and ' . $sectionLabel . ' are for your reference only.',
            '2. Enter the Route using its exact name from the Routes sheet, or pick it from the dropdown.',
            '3. Select the Vehicle (by Vehicle No or Vehicle Name) from the Vehicles sheet, or pick it from the dropdown.',
            '4. Select the Stop from the Stops sheet, or pick it from the dropdown. The Stop must belong to the Route you entered - check the "Route" column on the Stops sheet.',
            '5. Enter the Start Date as DD-MM-YYYY (e.g. 01-08-2026).',
            '6. Enter the Transport Fee for this assignment.',
            '7. A student who already has a transport assignment has their current Route/Vehicle/Stop/Start Date/Transport Fee pre-filled - edit those fields to update the assignment.',
            '8. Do not add, remove or reorder rows for a different student.',
            '9. Upload the completed file using the bulk upload option, then review the validation preview before confirming the import.',
            '10. Rows marked invalid will not be imported; download the error report, fix those rows, and re-upload if needed.',
            'Note: the Route/Vehicle/Stop dropdowns on the Transport Assignment sheet only cover the first ' . self::MAX_DROPDOWN_ROWS . ' data rows and list every stop for the branch (not filtered by route) - the Route/Stop combination is still checked when you upload the file.',
        );

        foreach ($lines as $index => $line) {
            $sheet->setCellValueByColumnAndRow(0, $index + 1, $line);
        }
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getColumnDimension('A')->setWidth(120);
        $sheet->getStyle('A1:A' . count($lines))->getAlignment()->setWrapText(true);
    }

    /**
     * @param string[] $headers
     * @param array<int,array<int,mixed>> $rows
     */
    private function writeSimpleTable(PHPExcel_Worksheet $sheet, array $headers, array $rows): void
    {
        foreach ($headers as $index => $label) {
            $sheet->setCellValueByColumnAndRow($index, 1, $label);
        }
        $sheet->getStyle(PHPExcel_Cell::stringFromColumnIndex(0) . '1:' . PHPExcel_Cell::stringFromColumnIndex(count($headers) - 1) . '1')->getFont()->setBold(true);

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $colIndex => $value) {
                $sheet->setCellValueByColumnAndRow($colIndex, $rowIndex + 2, $value);
            }
        }

        foreach (range(0, count($headers) - 1) as $colIndex) {
            $sheet->getColumnDimensionByColumn($colIndex)->setAutoSize(true);
        }
    }

    /**
     * Wires the Route/Vehicle/Stop columns on the main sheet to TYPE_LIST
     * validations sourced from the reference sheets. PHPExcel has no
     * "apply to a whole column" call - one PHPExcel_Cell_DataValidation
     * instance is set per cell, capped at MAX_DROPDOWN_ROWS.
     */
    private function applyDropdowns(PHPExcel $workbook, int $routeRowCount, int $vehicleRowCount, int $stopRowCount): void
    {
        $sheet = $workbook->getSheetByName('Transport Assignment');

        $this->applyListValidation($sheet, 'D', "'Routes'!\$B\$2:\$B\$" . max(2, $routeRowCount + 1), 'Pick a Route', 'Choose a route from the Routes sheet.');
        $this->applyListValidation($sheet, 'E', "'Vehicles'!\$B\$2:\$B\$" . max(2, $vehicleRowCount + 1), 'Pick a Vehicle', 'Choose a vehicle from the Vehicles sheet.');
        $this->applyListValidation($sheet, 'F', "'Stops'!\$B\$2:\$B\$" . max(2, $stopRowCount + 1), 'Pick a Stop', 'Choose a stop from the Stops sheet. It must belong to the Route you entered.');
    }

    private function applyListValidation(PHPExcel_Worksheet $sheet, string $column, string $formula, string $promptTitle, string $prompt): void
    {
        for ($row = 2; $row <= self::MAX_DROPDOWN_ROWS + 1; $row++) {
            $validation = $sheet->getCell($column . $row)->getDataValidation();
            $validation->setType(PHPExcel_Cell_DataValidation::TYPE_LIST);
            $validation->setErrorStyle(PHPExcel_Cell_DataValidation::STYLE_INFORMATION);
            $validation->setAllowBlank(true);
            $validation->setShowInputMessage(true);
            $validation->setShowErrorMessage(true);
            $validation->setShowDropDown(false);
            $validation->setPromptTitle($promptTitle);
            $validation->setPrompt($prompt);
            $validation->setFormula1($formula);
        }
    }
}
