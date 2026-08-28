<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Builds and streams the dynamic, branch-specific Excel template for the
 * human-readable transport bulk upload: a fillable "Transport Assignment"
 * sheet (with Route/Vehicle/Stop dropdowns) plus reference sheets for
 * Students/Routes/Vehicles/Stops and an Instructions sheet, generated fresh
 * from the branch's own data every time - never hardcoded, per req. #2/#3.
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

    /** @var object holder exposing StudentModel's public methods */
    private $studentModel;

    public function __construct($transportModel = null, $studentModel = null)
    {
        $ci = &get_instance();
        $ci->load->library('PHPExcel');
        $ci->load->library('PhpExcelOutputGuard');

        if ($transportModel === null) {
            $ci->load->model('TransportModel');
            $transportModel = $ci->TransportModel;
        }
        if ($studentModel === null) {
            $ci->load->model('StudentModel');
            $studentModel = $ci->StudentModel;
        }

        $this->transportModel = $transportModel;
        $this->studentModel = $studentModel;
    }

    public function stream($branchID): void
    {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="transport-bulk-assignment-template.xlsx"');
        header('Cache-Control: max-age=0');

        PhpExcelOutputGuard::run(function () use ($branchID) {
            $workbook = $this->buildWorkbook($branchID);
            $writer = PHPExcel_IOFactory::createWriter($workbook, 'Excel2007');
            $writer->save('php://output');
        });

        exit;
    }

    private function buildWorkbook($branchID): PHPExcel
    {
        $routes = $this->transportModel->getRoutesForBranch($branchID);
        $vehicles = $this->transportModel->getVehiclesForBranch($branchID);
        $stops = $this->transportModel->getStopsWithRouteForBranch($branchID);
        $vehicleRoutePairs = $this->transportModel->getVehicleRouteAssignmentsForBranch($branchID);
        $students = $this->studentModel->getActiveStudentsForBranch($branchID);

        $workbook = new PHPExcel();
        $workbook->removeSheetByIndex(0);

        $this->writeAssignmentSheet($workbook, $routes, $vehicles, $stops, $vehicleRoutePairs);
        $this->writeStudentsSheet($workbook, $students);
        $routeRowCount = $this->writeRoutesSheet($workbook, $routes);
        $vehicleRowCount = $this->writeVehiclesSheet($workbook, $vehicles);
        $stopRowCount = $this->writeStopsSheet($workbook, $stops);
        $this->writeInstructionsSheet($workbook);

        $this->applyDropdowns($workbook, $routeRowCount, $vehicleRowCount, $stopRowCount);

        $workbook->setActiveSheetIndex(0);

        return $workbook;
    }

    /**
     * @param array<int,array<string,mixed>> $routes
     * @param array<int,array<string,mixed>> $vehicles
     * @param array<int,array<string,mixed>> $stops
     * @param array<int,array{route_id:int,vehicle_id:int}> $vehicleRoutePairs
     */
    private function writeAssignmentSheet(PHPExcel $workbook, array $routes, array $vehicles, array $stops, array $vehicleRoutePairs): void
    {
        $sheet = $workbook->createSheet(0);
        $sheet->setTitle('Transport Assignment');

        $headers = array('Admission No', 'Student Name', 'Route', 'Vehicle', 'Stop', 'Start Date', 'Transport Fee');
        foreach ($headers as $index => $label) {
            $sheet->setCellValueByColumnAndRow($index, 1, $label);
        }
        $sheet->getStyle('A1:G1')->getFont()->setBold(true);
        foreach (range('A', 'G') as $colLetter) {
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        $sample = $this->buildSampleRows($routes, $vehicles, $stops, $vehicleRoutePairs);
        foreach ($sample as $rowIndex => $row) {
            $excelRow = $rowIndex + 2;
            $sheet->setCellValueByColumnAndRow(0, $excelRow, $row['admission_no']);
            $sheet->setCellValueByColumnAndRow(1, $excelRow, $row['student_name']);
            $sheet->setCellValueByColumnAndRow(2, $excelRow, $row['route']);
            $sheet->setCellValueByColumnAndRow(3, $excelRow, $row['vehicle']);
            $sheet->setCellValueByColumnAndRow(4, $excelRow, $row['stop']);
            $sheet->setCellValueByColumnAndRow(5, $excelRow, $row['start_date']);
            $sheet->setCellValueByColumnAndRow(6, $excelRow, $row['transport_fee']);
        }
    }

    /**
     * Picks real branch data for the sample rows whenever a valid
     * route+vehicle+stop combination already exists, so the shipped sample
     * is guaranteed importable; falls back to clearly-marked placeholder
     * rows for a brand-new branch with no transport data yet.
     *
     * @param array<int,array<string,mixed>> $routes
     * @param array<int,array<string,mixed>> $vehicles
     * @param array<int,array<string,mixed>> $stops
     * @param array<int,array{route_id:int,vehicle_id:int}> $vehicleRoutePairs
     * @return array<int,array{admission_no:string,student_name:string,route:string,vehicle:string,stop:string,start_date:string,transport_fee:string}>
     */
    private function buildSampleRows(array $routes, array $vehicles, array $stops, array $vehicleRoutePairs): array
    {
        $routesById = array();
        foreach ($routes as $route) {
            $routesById[(int) $route['id']] = $route['route_title'];
        }
        $vehiclesById = array();
        foreach ($vehicles as $vehicle) {
            $vehiclesById[(int) $vehicle['id']] = $vehicle['vehicle_model'];
        }
        $stopsByRoute = array();
        foreach ($stops as $stop) {
            $stopsByRoute[(int) $stop['fk_route_id']][] = $stop['stop_name'];
        }

        $today = date('d-m-Y');
        $rows = array();
        $sampleCount = 0;

        foreach ($vehicleRoutePairs as $pair) {
            if ($sampleCount >= 2) {
                break;
            }
            $routeId = (int) $pair['route_id'];
            $vehicleId = (int) $pair['vehicle_id'];
            $routeTitle = $routesById[$routeId] ?? null;
            $vehicleName = $vehiclesById[$vehicleId] ?? null;
            $routeStops = $stopsByRoute[$routeId] ?? array();

            if ($routeTitle === null || $vehicleName === null || empty($routeStops)) {
                continue;
            }

            $sampleCount++;
            $rows[] = array(
                'admission_no' => 'STU00' . $sampleCount,
                'student_name' => '(replace with real student name)',
                'route' => $routeTitle,
                'vehicle' => $vehicleName,
                'stop' => $routeStops[0],
                'start_date' => $today,
                'transport_fee' => '1200',
            );
        }

        if (empty($rows)) {
            $rows[] = array(
                'admission_no' => 'STU001-SAMPLE',
                'student_name' => 'Rahul Kumar',
                'route' => 'Route A',
                'vehicle' => 'Bus 01',
                'stop' => 'City Centre',
                'start_date' => $today,
                'transport_fee' => '1200',
            );
            $rows[] = array(
                'admission_no' => 'STU002-SAMPLE',
                'student_name' => 'Amit Kumar',
                'route' => 'Route A',
                'vehicle' => 'Bus 01',
                'stop' => 'School Gate',
                'start_date' => $today,
                'transport_fee' => '1200',
            );
        }

        return $rows;
    }

    /**
     * @param array<int,array<string,mixed>> $students
     */
    private function writeStudentsSheet(PHPExcel $workbook, array $students): void
    {
        $sheet = $workbook->createSheet(1);
        $sheet->setTitle('Students');
        $this->writeSimpleTable($sheet, array('Admission No', 'Student Name', 'Class', 'Section'), array_map(static function (array $student): array {
            return array($student['admission_no'], $student['full_name'], $student['class'] ?? '', $student['section'] ?? '');
        }, $students));
    }

    /**
     * @param array<int,array<string,mixed>> $routes
     */
    private function writeRoutesSheet(PHPExcel $workbook, array $routes): int
    {
        $sheet = $workbook->createSheet(2);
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
        $sheet = $workbook->createSheet(3);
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
        $sheet = $workbook->createSheet(4);
        $sheet->setTitle('Stops');
        $rows = array();
        foreach ($stops as $index => $stop) {
            $rows[] = array('S' . str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT), $stop['stop_name'], $stop['route_title']);
        }
        $this->writeSimpleTable($sheet, array('Stop Code', 'Stop Name', 'Route'), $rows);
        return count($rows);
    }

    private function writeInstructionsSheet(PHPExcel $workbook): void
    {
        $sheet = $workbook->createSheet(5);
        $sheet->setTitle('Instructions');

        $lines = array(
            'How to fill this template',
            '1. Select the student using Admission No (from the Students sheet). Student Name is for your own verification only and is not used for matching.',
            '2. Enter the Route using its exact name from the Routes sheet, or pick it from the dropdown.',
            '3. Select the Vehicle (by Vehicle No or Vehicle Name) from the Vehicles sheet, or pick it from the dropdown.',
            '4. Select the Stop from the Stops sheet, or pick it from the dropdown. The Stop must belong to the Route you entered - check the "Route" column on the Stops sheet.',
            '5. Enter the Start Date as DD-MM-YYYY (e.g. 01-08-2026).',
            '6. Enter the Transport Fee for this assignment.',
            '7. Do not enter database IDs anywhere - every value here is matched by name automatically.',
            '8. Upload the completed file using the bulk upload option, then review the validation preview before confirming the import.',
            '9. Rows marked invalid will not be imported; download the error report, fix those rows, and re-upload if needed.',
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

        $this->applyListValidation($sheet, 'C', "'Routes'!\$B\$2:\$B\$" . max(2, $routeRowCount + 1), 'Pick a Route', 'Choose a route from the Routes sheet.');
        $this->applyListValidation($sheet, 'D', "'Vehicles'!\$B\$2:\$B\$" . max(2, $vehicleRowCount + 1), 'Pick a Vehicle', 'Choose a vehicle from the Vehicles sheet.');
        $this->applyListValidation($sheet, 'E', "'Stops'!\$B\$2:\$B\$" . max(2, $stopRowCount + 1), 'Pick a Stop', 'Choose a stop from the Stops sheet. It must belong to the Route you entered.');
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
