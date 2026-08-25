<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class TransportBulkUpload extends MY_Controller
{

    public function __construct()
    {
        parent::__construct();
        $this->load->model('TransportModel');
        $this->load->model('FeesCollectionModel');
        $this->load->model('CommonModel');
        $this->load->model('StudentModel');
        $this->load->model('NotificationModel');
        $this->load->model('BranchModel');
        $this->load->helper('notification_helper');
        $this->load->helper('Main_helper');
        $this->load->library('PHPExcel');
    }

    /*-----------------------------------TRANSPORT BULK ROUTES ASSIGN OPTION START HERE---------------------------------------------------*/

    /**
     * Bulk-assigns transport routes to multiple students from an uploaded
     * .xlsx file, reusing the same insert/notification logic as
     * assignTransportRoutesStudent() for every valid row.
     */
    public function assignTransportRoutesStudentBulk()
    {
        $this->validateRequest('POST');
        $response = null;

        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];

            if (!$this->hasUploadedTransportBulkFile()) {
                $response = array('Status' => "Failed", 'data' => [], "msg" => "Please choose a file to upload");
            } elseif (!$this->isUploadedTransportBulkXlsx()) {
                $response = array('Status' => "Failed", 'data' => [], "msg" => "Please upload a valid .xlsx file");
            } else {
                $parsedExcel = $this->parseBulkTransportExcel($_FILES['file']['tmp_name']);
                if ($parsedExcel === null) {
                    $response = array('Status' => "Failed", 'data' => [], "msg" => "The uploaded Excel file could not be read. Please upload a valid .xlsx file");
                } else {
                    $missingHeaders = $this->getMissingBulkTransportHeaders($parsedExcel['headers']);
                    if (!empty($missingHeaders)) {
                        $response = array('Status' => "Failed", 'data' => [], "msg" => "Missing required column(s): " . implode(', ', $missingHeaders));
                    } else {
                        $response = $this->processBulkTransportRows($parsedExcel['rows'], $branchID);
                    }
                }
            }
        } catch (Exception $e) {
            http_response_code('401');
            $response = array("status" => false, "message" => $e->getMessage());
        }

        echo json_encode($response);
    }

    private function hasUploadedTransportBulkFile(): bool
    {
        return isset($_FILES['file'])
            && !empty($_FILES['file']['name'])
            && !empty($_FILES['file']['tmp_name'])
            && (int) ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;
    }

    private function isUploadedTransportBulkXlsx(): bool
    {
        return strtolower(pathinfo((string) $_FILES['file']['name'], PATHINFO_EXTENSION)) === 'xlsx';
    }

    /**
     * Loads the workbook and flattens it into headers + data rows, mirroring
     * Student::parse_excel_and_insert()'s cell-collection approach. Shared by
     * every bulk-upload endpoint in this controller so the Excel flattening
     * logic exists in exactly one place.
     *
     * @return array{headers: string[], rows: array<int,array<string,mixed>>}|null
     */
    private function parseUploadedBulkXlsx(string $file, string $logContext, string $logIdPrefix): ?array
    {
        try {
            // The extension is already confirmed to be .xlsx, so the reader is
            // instantiated directly instead of going through PHPExcel_IOFactory::load()'s
            // format auto-detection, which also probes the legacy binary Excel5 reader.
            $reader = \PHPExcel_IOFactory::createReader('Excel2007');
            $workbook = $reader->load($file);
        } catch (Throwable $throwable) {
            $this->logApiError($logContext, uniqid($logIdPrefix, true), $throwable);
            return null;
        }

        $sheet = $workbook->getActiveSheet();
        $headers = array();
        $rows = array();

        foreach ($sheet->getCellCollection() as $cellCoordinate) {
            $cell = $sheet->getCell($cellCoordinate);
            $column = $cell->getColumn();
            $rowNumber = $cell->getRow();
            $value = $cell->getValue();

            if ($rowNumber == 1) {
                $headers[$column] = trim((string) $value);
                continue;
            }

            if (!isset($headers[$column])) {
                continue;
            }

            if (!isset($rows[$rowNumber - 2])) {
                $rows[$rowNumber - 2] = array_fill_keys(array_values($headers), '');
            }
            $rows[$rowNumber - 2][$headers[$column]] = $value;
        }

        return array('headers' => array_values($headers), 'rows' => $rows);
    }

    private function parseBulkTransportExcel(string $file): ?array
    {
        return $this->parseUploadedBulkXlsx($file, 'TransportBulkUpload', 'ttb_parse_');
    }

    /**
     * @param string[] $headers
     * @param string[] $required
     * @return string[]
     */
    private function findMissingBulkHeaders(array $headers, array $required): array
    {
        return array_values(array_diff($required, $headers));
    }

    /**
     * @param string[] $headers
     * @return string[]
     */
    private function getMissingBulkTransportHeaders(array $headers): array
    {
        return $this->findMissingBulkHeaders($headers, array('student_id', 'fk_route_id', 'vehicle_id', 'start_date', 'stop_id', 'rootCost'));
    }

    /**
     * Validates every row, inserts the valid ones, and returns the
     * row-by-row result payload for the API response.
     *
     * @param array<int,array<string,mixed>> $rows
     */
    private function processBulkTransportRows(array $rows, $branchID): array
    {
        $lookups = $this->loadBulkTransportLookups($branchID, $rows);

        $results = array();
        $seenStudentIds = array();
        $successCount = 0;
        $failedCount = 0;
        $rowNumber = 1;

        foreach ($rows as $row) {
            $rowNumber++;
            if ($this->isBulkTransportRowEmpty($row)) {
                continue;
            }

            $rowResult = $this->processSingleBulkTransportRow($row, $rowNumber, $branchID, $lookups, $seenStudentIds);
            $results[] = $rowResult;

            if ($rowResult['status'] === 'Success') {
                $successCount++;
            } else {
                $failedCount++;
            }
        }

        if ($successCount + $failedCount === 0) {
            return array('Status' => "Failed", 'data' => [], "msg" => "No data rows found in the uploaded Excel file");
        }

        return array(
            'Status' => "Success",
            'msg' => "Transport bulk upload completed.",
            'data' => array(
                'total_rows' => $successCount + $failedCount,
                'success_count' => $successCount,
                'failed_count' => $failedCount,
                'rows' => $results,
            ),
        );
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array{students:int[],routes:int[],vehicles:int[],stopRouteMap:array<int,int>}
     */
    private function loadBulkTransportLookups($branchID, array $rows): array
    {
        $studentIds = array();
        $routeIds = array();
        $vehicleIds = array();
        $stopIds = array();

        foreach ($rows as $row) {
            if ($this->isBulkTransportRowEmpty($row)) {
                continue;
            }
            $this->collectBulkTransportRowId($row, 'student_id', $studentIds);
            $this->collectBulkTransportRowId($row, 'fk_route_id', $routeIds);
            $this->collectBulkTransportRowId($row, 'vehicle_id', $vehicleIds);
            $this->collectBulkTransportRowId($row, 'stop_id', $stopIds);
        }

        return array(
            'students' => $this->TransportModel->getExistingStudentIdsForBranch($branchID, array_unique($studentIds)),
            'routes' => $this->TransportModel->getExistingRouteIdsForBranch($branchID, array_unique($routeIds)),
            'vehicles' => $this->TransportModel->getExistingVehicleIdsForBranch($branchID, array_unique($vehicleIds)),
            'stopRouteMap' => $this->TransportModel->getStopRouteMapByIds(array_unique($stopIds)),
        );
    }

    /**
     * @param array<string,mixed> $row
     * @param int[] $bucket
     */
    private function collectBulkTransportRowId(array $row, string $field, array &$bucket): void
    {
        if (isset($row[$field]) && is_numeric($row[$field])) {
            $bucket[] = (int) $row[$field];
        }
    }

    private function isBulkTransportRowEmpty(array $row): bool
    {
        foreach ($row as $value) {
            if ($value !== null && trim((string) $value) !== '') {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<string,mixed> $row
     * @param array{students:int[],routes:int[],vehicles:int[],stopRouteMap:array<int,int>} $lookups
     * @param int[] $seenStudentIds
     */
    private function processSingleBulkTransportRow(array $row, int $rowNumber, $branchID, array $lookups, array &$seenStudentIds): array
    {
        $studentIdForReport = $this->extractBulkTransportRowStudentId($row);

        $fieldError = $this->validateBulkTransportRowFields($row);
        if ($fieldError !== null) {
            return $this->buildBulkTransportRowResult($rowNumber, $studentIdForReport, 'Failed', $fieldError);
        }

        $normalizedRow = $this->normalizeBulkTransportRow($row);

        $businessError = $this->resolveBulkTransportRowError($normalizedRow, $lookups, $seenStudentIds);
        if ($businessError !== null) {
            return $this->buildBulkTransportRowResult($rowNumber, $normalizedRow['student_id'], 'Failed', $businessError);
        }

        return $this->insertAndNotifyBulkTransportRow($rowNumber, $branchID, $normalizedRow);
    }

    /**
     * @param array{student_id:int,fk_route_id:int,vehicle_id:int,stop_id:int,start_date:string,rootCost:float} $normalizedRow
     */
    private function insertAndNotifyBulkTransportRow(int $rowNumber, $branchID, array $normalizedRow): array
    {
        try {
            $inserted = $this->insertBulkTransportRow($normalizedRow);
        } catch (Throwable $throwable) {
            $this->logApiError('TransportBulkUpload', uniqid('ttb_row_', true), $throwable);
            return $this->buildBulkTransportRowResult($rowNumber, $normalizedRow['student_id'], 'Failed', 'Unable to process this row due to a server error.');
        }

        if (!$inserted) {
            return $this->buildBulkTransportRowResult($rowNumber, $normalizedRow['student_id'], 'Failed', 'This student already assigned to a route');
        }

        $this->sendBulkTransportNotification($branchID, $normalizedRow);

        return $this->buildBulkTransportRowResult($rowNumber, $normalizedRow['student_id'], 'Success', 'Transport assigned successfully.');
    }

    /**
     * @param array<string,mixed> $row
     */
    private function extractBulkTransportRowStudentId(array $row)
    {
        $value = $row['student_id'] ?? null;
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        return is_numeric($value) ? (int) $value : $value;
    }

    /**
     * Structural validation: required fields present and well-formed.
     *
     * @param array<string,mixed> $row
     */
    private function validateBulkTransportRowFields(array $row): ?string
    {
        $missingFieldError = $this->findMissingBulkTransportField($row);
        if ($missingFieldError !== null) {
            return $missingFieldError;
        }

        $invalidIdError = $this->findInvalidBulkTransportIdField($row);
        if ($invalidIdError !== null) {
            return $invalidIdError;
        }

        return $this->validateBulkTransportCostAndDate($row);
    }

    /**
     * @param array<string,mixed> $row
     */
    private function findMissingBulkTransportField(array $row): ?string
    {
        foreach (array('student_id', 'fk_route_id', 'vehicle_id', 'start_date', 'stop_id', 'rootCost') as $field) {
            if (!isset($row[$field]) || trim((string) $row[$field]) === '') {
                return 'Missing required field: ' . $field;
            }
        }

        return null;
    }

    /**
     * @param array<string,mixed> $row
     */
    private function findInvalidBulkTransportIdField(array $row): ?string
    {
        foreach (array('student_id', 'fk_route_id', 'vehicle_id', 'stop_id') as $idField) {
            if (!is_numeric($row[$idField])) {
                return 'Invalid ' . $idField . ' value';
            }
        }

        return null;
    }

    /**
     * @param array<string,mixed> $row
     */
    private function validateBulkTransportCostAndDate(array $row): ?string
    {
        if (!is_numeric($row['rootCost']) || (float) $row['rootCost'] < 0) {
            return 'Invalid rootCost value';
        }

        if ($this->normalizeBulkTransportDate($row['start_date']) === null) {
            return 'Invalid start_date, expected format YYYY-MM-DD';
        }

        return null;
    }

    /**
     * @param array<string,mixed> $row
     * @return array{student_id:int,fk_route_id:int,vehicle_id:int,stop_id:int,start_date:string,rootCost:float}
     */
    private function normalizeBulkTransportRow(array $row): array
    {
        return array(
            'student_id' => (int) $row['student_id'],
            'fk_route_id' => (int) $row['fk_route_id'],
            'vehicle_id' => (int) $row['vehicle_id'],
            'stop_id' => (int) $row['stop_id'],
            'start_date' => (string) $this->normalizeBulkTransportDate($row['start_date']),
            'rootCost' => (float) $row['rootCost'],
        );
    }

    private function normalizeBulkTransportDate($value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        if (is_numeric($value)) {
            $formatted = \PHPExcel_Style_NumberFormat::toFormattedString($value, 'YYYY-MM-DD');
            return $this->isValidBulkTransportDate($formatted) ? $formatted : null;
        }

        $stringValue = trim((string) $value);
        return $this->isValidBulkTransportDate($stringValue) ? $stringValue : null;
    }

    private function isValidBulkTransportDate(string $value): bool
    {
        $dateTime = DateTime::createFromFormat('Y-m-d', $value);
        return $dateTime !== false && $dateTime->format('Y-m-d') === $value;
    }

    /**
     * Business-rule validation: branch ownership, route/stop relationship
     * and in-file duplicates.
     *
     * @param array{student_id:int,fk_route_id:int,vehicle_id:int,stop_id:int} $normalizedRow
     * @param array{students:int[],routes:int[],vehicles:int[],stopRouteMap:array<int,int>} $lookups
     * @param int[] $seenStudentIds
     */
    private function resolveBulkTransportRowError(array $normalizedRow, array $lookups, array &$seenStudentIds): ?string
    {
        $studentId = $normalizedRow['student_id'];

        if (in_array($studentId, $seenStudentIds, true)) {
            return 'Duplicate row for this student in the uploaded file';
        }
        $seenStudentIds[] = $studentId;

        $ownershipError = $this->findBulkTransportOwnershipError($normalizedRow, $lookups);
        if ($ownershipError !== null) {
            return $ownershipError;
        }

        return $this->findBulkTransportStopRouteMismatch($normalizedRow, $lookups);
    }

    /**
     * @param array{student_id:int,fk_route_id:int,vehicle_id:int} $normalizedRow
     * @param array{students:int[],routes:int[],vehicles:int[]} $lookups
     */
    private function findBulkTransportOwnershipError(array $normalizedRow, array $lookups): ?string
    {
        $checks = array(
            'student_id' => array($lookups['students'], 'Student not found for this branch'),
            'fk_route_id' => array($lookups['routes'], 'Route not found for this branch'),
            'vehicle_id' => array($lookups['vehicles'], 'Vehicle not found for this branch'),
        );

        foreach ($checks as $field => list($validIds, $errorMessage)) {
            if (!in_array($normalizedRow[$field], $validIds, true)) {
                return $errorMessage;
            }
        }

        return null;
    }

    /**
     * @param array{fk_route_id:int,stop_id:int} $normalizedRow
     * @param array{stopRouteMap:array<int,int>} $lookups
     */
    private function findBulkTransportStopRouteMismatch(array $normalizedRow, array $lookups): ?string
    {
        $stopRouteId = $lookups['stopRouteMap'][$normalizedRow['stop_id']] ?? null;
        if ($stopRouteId === null || $stopRouteId !== $normalizedRow['fk_route_id']) {
            return 'Stop does not belong to the selected route';
        }

        return null;
    }

    /**
     * @param array{student_id:int,fk_route_id:int,vehicle_id:int,stop_id:int,start_date:string,rootCost:float} $normalizedRow
     */
    private function insertBulkTransportRow(array $normalizedRow): bool
    {
        $studentTransportRoutes = array(
            'fk_student_id' => $normalizedRow['student_id'],
            'fk_route_id' => $normalizedRow['fk_route_id'],
            'vehicle_id' => $normalizedRow['vehicle_id'],
            'start_date' => $normalizedRow['start_date'],
            'stop_id' => $normalizedRow['stop_id'],
            'rootCost' => $normalizedRow['rootCost'],
            'status' => 'Active',
        );

        return (bool) $this->FeesCollectionModel->add_receipt_transctions($studentTransportRoutes);
    }

    /**
     * Same notification as assignTransportRoutesStudent(), isolated so a
     * notification failure never turns a successful insert into a failed row.
     *
     * @param array{student_id:int,rootCost:float,start_date:string} $normalizedRow
     */
    private function sendBulkTransportNotification($branchID, array $normalizedRow): void
    {
        try {
            $studentToken = $this->NotificationModel->getpushNotificationStudentTransportAndNameById($branchID, $normalizedRow['student_id']);
            if (count($studentToken) === 0) {
                return;
            }

            $branchName = $this->BranchModel->getBranchDetails($branchID);
            $title = "Transport Assiged";
            $stopName = $studentToken[0]['stop_name'];
            $routeTitle = $studentToken[0]['route_title'];
            $studentName = $studentToken[0]['full_name'];
            $routeCost = $normalizedRow['rootCost'];
            $startDate = $normalizedRow['start_date'];

            $message = "Dear Parents,\n\nThis is to inform you that your ward, $studentName, has been assigned to the route vehicle \"$routeTitle\" for our school transportation. The assigned stop is \"$stopName\". The route cost for this assignment is $routeCost. Your student will start using this transportation service from $startDate.\n\nThank you.\n\nSincerely,\n";
            $message .= $branchName[0]['branch_name'] ? $branchName[0]['branch_name'] : "Principal";

            pushnotificationCommunicationNew($title, $message, $studentToken[0]['device_token'], 'NoticeBoard', $branchID);

            $notificationData = array(
                "student_id" => $normalizedRow['student_id'],
                "fk_branchID" => $branchID,
                "type" => 'student',
                "message" => $message,
                "title" => $title,
            );
            $this->CommonModel->data_insert('notification_table', $notificationData);
        } catch (Throwable $throwable) {
            $this->logApiError('TransportBulkUploadNotification', uniqid('ttb_notify_', true), $throwable);
        }
    }

    private function buildBulkTransportRowResult(int $rowNumber, $studentId, string $status, string $message): array
    {
        return array(
            'row' => $rowNumber,
            'student_id' => $studentId,
            'status' => $status,
            'message' => $message,
        );
    }

    /*-----------------------------------TRANSPORT BULK ROUTES ASSIGN OPTION END HERE---------------------------------------------------*/

    /*-----------------------------------TRANSPORT ROUTE BULK UPLOAD OPTION START HERE---------------------------------------------------*/

    /**
     * Bulk-creates transport routes from an uploaded .xlsx file, reusing the
     * same insert logic as addroute() for every valid row.
     */
    public function uploadroutebyCSV()
    {
        $this->validateRequest('POST');
        $response = null;

        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];

            if (!$this->hasUploadedTransportBulkFile()) {
                $response = array('Status' => "Failed", 'data' => [], "msg" => "Please choose a file to upload");
            } elseif (!$this->isUploadedTransportBulkXlsx()) {
                $response = array('Status' => "Failed", 'data' => [], "msg" => "Please upload a valid .xlsx file");
            } else {
                $parsedExcel = $this->parseBulkRouteExcel($_FILES['file']['tmp_name']);
                if ($parsedExcel === null) {
                    $response = array('Status' => "Failed", 'data' => [], "msg" => "The uploaded Excel file could not be read. Please upload a valid .xlsx file");
                } else {
                    $missingHeaders = $this->getMissingBulkRouteHeaders($parsedExcel['headers']);
                    if (!empty($missingHeaders)) {
                        $response = array('Status' => "Failed", 'data' => [], "msg" => "Invalid Excel format. Required columns: title, fare, note.");
                    } else {
                        $response = $this->processBulkRouteRows($parsedExcel['rows'], $branchID);
                    }
                }
            }
        } catch (Exception $e) {
            http_response_code('401');
            $response = array("status" => false, "message" => $e->getMessage());
        }

        echo json_encode($response);
    }

    private function parseBulkRouteExcel(string $file): ?array
    {
        return $this->parseUploadedBulkXlsx($file, 'TransportRouteBulkUpload', 'trb_parse_');
    }

    /**
     * @param string[] $headers
     * @return string[]
     */
    private function getMissingBulkRouteHeaders(array $headers): array
    {
        return $this->findMissingBulkHeaders($headers, array('title', 'fare', 'note'));
    }

    /**
     * Validates every row, inserts the valid ones, and returns the
     * row-by-row result payload for the API response.
     *
     * @param array<int,array<string,mixed>> $rows
     */
    private function processBulkRouteRows(array $rows, $branchID): array
    {
        $existingTitles = $this->loadBulkRouteExistingTitles($branchID, $rows);

        $results = array();
        $seenTitles = array();
        $successCount = 0;
        $failedCount = 0;
        $rowNumber = 1;

        foreach ($rows as $row) {
            $rowNumber++;
            if ($this->isBulkTransportRowEmpty($row)) {
                continue;
            }

            $rowResult = $this->processSingleBulkRouteRow($row, $rowNumber, $branchID, $existingTitles, $seenTitles);
            $results[] = $rowResult;

            if ($rowResult['status'] === 'Success') {
                $successCount++;
            } else {
                $failedCount++;
            }
        }

        if ($successCount + $failedCount === 0) {
            return array('Status' => "Failed", 'data' => [], "msg" => "No data rows found in the uploaded Excel file");
        }

        $message = $failedCount === 0
            ? "Route bulk upload completed."
            : "Route bulk upload completed with some failed rows.";

        return array(
            'Status' => "Success",
            'msg' => $message,
            'data' => array(
                'total_rows' => $successCount + $failedCount,
                'success_count' => $successCount,
                'failed_count' => $failedCount,
                'rows' => $results,
            ),
        );
    }

    /**
     * Preloads every branch-scoped title collision in one query so row
     * validation never issues a database query per row.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return string[]
     */
    private function loadBulkRouteExistingTitles($branchID, array $rows): array
    {
        $titles = array();

        foreach ($rows as $row) {
            if ($this->isBulkTransportRowEmpty($row)) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? ''));
            if ($title !== '') {
                $titles[] = $title;
            }
        }

        return $this->TransportModel->getExistingRouteTitlesForBranch($branchID, array_unique($titles));
    }

    /**
     * @param array<string,mixed> $row
     * @param string[] $existingTitles
     * @param string[] $seenTitles
     */
    private function processSingleBulkRouteRow(array $row, int $rowNumber, $branchID, array $existingTitles, array &$seenTitles): array
    {
        $titleForReport = trim((string) ($row['title'] ?? ''));

        $fieldError = $this->validateBulkRouteRowFields($row);
        if ($fieldError !== null) {
            return $this->buildBulkRouteRowResult($rowNumber, $titleForReport, 'Failed', $fieldError);
        }

        $normalizedRow = $this->normalizeBulkRouteRow($row);

        $businessError = $this->resolveBulkRouteRowError($normalizedRow, $existingTitles, $seenTitles);
        if ($businessError !== null) {
            return $this->buildBulkRouteRowResult($rowNumber, $normalizedRow['title'], 'Failed', $businessError);
        }

        return $this->insertBulkRouteRow($rowNumber, $branchID, $normalizedRow);
    }

    /**
     * Structural validation: required fields present and well-formed.
     *
     * @param array<string,mixed> $row
     */
    private function validateBulkRouteRowFields(array $row): ?string
    {
        $titleError = $this->validateBulkRouteTitle($row);
        if ($titleError !== null) {
            return $titleError;
        }

        return $this->validateBulkRouteFare($row);
    }

    /**
     * @param array<string,mixed> $row
     */
    private function validateBulkRouteTitle(array $row): ?string
    {
        if (trim((string) ($row['title'] ?? '')) === '') {
            return 'Route title is required.';
        }

        return null;
    }

    /**
     * @param array<string,mixed> $row
     */
    private function validateBulkRouteFare(array $row): ?string
    {
        $fare = $row['fare'] ?? '';
        if (trim((string) $fare) === '') {
            return 'Fare is required.';
        }

        if (!is_numeric($fare) || (float) $fare < 0) {
            return 'Fare must be a valid non-negative number.';
        }

        return null;
    }

    /**
     * @param array<string,mixed> $row
     * @return array{title:string,fare:float,note:string}
     */
    private function normalizeBulkRouteRow(array $row): array
    {
        return array(
            'title' => trim((string) $row['title']),
            'fare' => (float) $row['fare'],
            'note' => trim((string) ($row['note'] ?? '')),
        );
    }

    /**
     * Business-rule validation: branch-scoped duplicates against the
     * database and in-file duplicates.
     *
     * @param array{title:string} $normalizedRow
     * @param string[] $existingTitles
     * @param string[] $seenTitles
     */
    private function resolveBulkRouteRowError(array $normalizedRow, array $existingTitles, array &$seenTitles): ?string
    {
        $title = $normalizedRow['title'];

        if (in_array($title, $seenTitles, true)) {
            return 'Duplicate route title in the uploaded file';
        }
        $seenTitles[] = $title;

        if (in_array($title, $existingTitles, true)) {
            return 'Route title already exists';
        }

        return null;
    }

    /**
     * @param array{title:string,fare:float,note:string} $normalizedRow
     */
    private function insertBulkRouteRow(int $rowNumber, $branchID, array $normalizedRow): array
    {
        $insertedData = array(
            'route_title' => $normalizedRow['title'],
            'fare' => $normalizedRow['fare'],
            'note' => $normalizedRow['note'],
            'fk_branchID' => $branchID,
            'is_active' => 'yes',
        );

        try {
            $inserted = $this->CommonModel->data_insert('transport_route', $insertedData);
        } catch (Throwable $throwable) {
            $this->logApiError('TransportRouteBulkUpload', uniqid('trb_row_', true), $throwable);
            return $this->buildBulkRouteRowResult($rowNumber, $normalizedRow['title'], 'Failed', 'Unable to process this row due to a server error.');
        }

        if (!$inserted) {
            return $this->buildBulkRouteRowResult($rowNumber, $normalizedRow['title'], 'Failed', 'Unable to process this row due to a server error.');
        }

        return $this->buildBulkRouteRowResult($rowNumber, $normalizedRow['title'], 'Success', 'Route added successfully.');
    }

    private function buildBulkRouteRowResult(int $rowNumber, string $title, string $status, string $message): array
    {
        return array(
            'row' => $rowNumber,
            'title' => $title,
            'status' => $status,
            'message' => $message,
        );
    }

    /*-----------------------------------TRANSPORT ROUTE BULK UPLOAD OPTION END HERE---------------------------------------------------*/
}

