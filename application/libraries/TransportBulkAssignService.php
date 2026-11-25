<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Transport bulk assignment: resolves the Excel/manual columns (student_id,
 * Route, Vehicle, Stop, Start Date, Transport Fee - see
 * TransportBulkExcelColumns for the shared column definition) to the
 * database ids the existing student_transport_routes table already stores,
 * validates route/vehicle/stop relationships and duplicates, and imports
 * the result inside one transaction.
 *
 * student_id (students.id) is the only student identifier this service
 * ever trusts - first_name/last_name/Class/Section are carried through
 * rows purely as display labels and are never used to look up or match a
 * student. Every id is re-derived from the current, branch-scoped database
 * state rather than trusting anything a client hands back, so a client
 * resubmitting a previous preview response (the stateless confirm step)
 * can't smuggle in a tampered or stale id, and a student_id from another
 * branch's database never resolves.
 *
 * Shared by the Excel path (TransportBulkUpload::validateBulkUpload()/
 * confirmBulkImport()) and the manual-assign path
 * (TransportBulkUpload::assignTransportRoutesManualBulk()), which builds
 * one synthetic row per selected student and calls importRows() exactly
 * like the Excel confirm step does - so both paths run identical
 * validation/insert/notification logic.
 */
class TransportBulkAssignService
{
    /** @var CI_DB_query_builder|CI_DB_driver|CI_DB_mysqli_driver */
    private $db;

    /** @var object holder exposing TransportModel's public methods */
    private $transportModel;

    /** @var object holder exposing StudentModel's public methods */
    private $studentModel;

    /** @var object holder exposing CommonModel's public methods */
    private $commonModel;

    /** @var object holder exposing NotificationModel's public methods */
    private $notificationModel;

    /** @var object holder exposing BranchModel's public methods */
    private $branchModel;

    public function __construct(
        $transportModel = null,
        $studentModel = null,
        $commonModel = null,
        $notificationModel = null,
        $branchModel = null
    ) {
        $ci = &get_instance();

        if ($transportModel === null) {
            $ci->load->model('TransportModel');
            $transportModel = $ci->TransportModel;
        }
        if ($studentModel === null) {
            $ci->load->model('StudentModel');
            $studentModel = $ci->StudentModel;
        }
        if ($commonModel === null) {
            $ci->load->model('CommonModel');
            $commonModel = $ci->CommonModel;
        }
        if ($notificationModel === null) {
            $ci->load->model('NotificationModel');
            $notificationModel = $ci->NotificationModel;
        }
        if ($branchModel === null) {
            $ci->load->model('BranchModel');
            $branchModel = $ci->BranchModel;
        }

        $ci->load->helper('notification_helper');
        $ci->load->library('PHPExcel');

        $this->db = $ci->db;
        $this->transportModel = $transportModel;
        $this->studentModel = $studentModel;
        $this->commonModel = $commonModel;
        $this->notificationModel = $notificationModel;
        $this->branchModel = $branchModel;
    }

    /**
     * Resolves every row against the current branch data without writing
     * anything - used both for the validate/preview endpoint and as the
     * first step of importRows() (which re-runs this rather than trusting
     * whatever a client sends back).
     *
     * @param array<int,array<string,mixed>> $rawRows each with student_id, first_name/last_name/class/section (labels only, optional), route, vehicle, stop, start_date, transport_fee, and an optional row number
     * @return array<int,array<string,mixed>>
     */
    public function validateRows($branchID, array $rawRows): array
    {
        $lookups = $this->preloadLookups($branchID);

        $studentIds = array();
        foreach ($rawRows as $raw) {
            $studentIdRaw = trim((string) ($raw['student_id'] ?? ''));
            if ($studentIdRaw !== '' && is_numeric($studentIdRaw)) {
                $studentIds[] = (int) $studentIdRaw;
            }
        }
        $studentMap = $this->studentModel->getStudentsByIdsForBranch($branchID, array_values(array_unique($studentIds)));

        $existingAssignments = $this->transportModel->getExistingTransportAssignmentsForStudents(array_keys($studentMap));

        $results = array();
        $seenStudentIds = array();
        $sequence = 0;

        foreach ($rawRows as $raw) {
            $sequence++;
            $rowNumber = isset($raw['row']) && is_numeric($raw['row']) ? (int) $raw['row'] : $sequence;
            $results[] = $this->resolveRow($raw, $rowNumber, $lookups, $studentMap, $existingAssignments, $seenStudentIds);
        }

        return $results;
    }

    /**
     * Re-validates every row from scratch (see validateRows()) and imports
     * the ones that pass, inside one transaction covering the whole batch:
     * an unexpected DB failure on one row rolls back every row already
     * written in this call, instead of leaving a partially-imported batch.
     * Push/notification-table side effects are deferred until after a
     * successful commit, so a later rollback can never leave a
     * notification referencing a write that didn't actually happen.
     *
     * @param array<int,array<string,mixed>> $rawRows
     * @return array{total:int,imported:int,skipped:int,failed:int,rows:array<int,array<string,mixed>>}
     */
    public function importRows($branchID, array $rawRows, string $duplicateAction): array
    {
        $resolvedRows = $this->validateRows($branchID, $rawRows);

        $outcomeRows = array();
        $pendingNotifications = array();
        $imported = 0;
        $skipped = 0;
        $failed = 0;

        $this->db->trans_begin();

        foreach ($resolvedRows as $row) {
            if ($row['status'] === 'Invalid') {
                $failed++;
                $outcomeRows[] = $this->withImportOutcome($row, 'Failed', $row['message']);
                continue;
            }

            if ($row['status'] === 'Duplicate' && $duplicateAction === 'skip') {
                $skipped++;
                $outcomeRows[] = $this->withImportOutcome($row, 'Skipped', 'Skipped - student already has a transport assignment.');
                continue;
            }

            [$writeOk, $message] = $this->writeAssignment($row);

            if ($writeOk) {
                $imported++;
                $outcomeRows[] = $this->withImportOutcome($row, 'Imported', $message);
                $pendingNotifications[] = $row;
            } else {
                $failed++;
                $outcomeRows[] = $this->withImportOutcome($row, 'Failed', $message);
            }
        }

        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();
            return $this->buildFailedBatchResult($resolvedRows);
        }
        $this->db->trans_commit();

        foreach ($pendingNotifications as $row) {
            $this->notifyTransportAssignment($branchID, array(
                'student_id' => $row['resolved']['student_id'],
                'rootCost' => $row['transport_fee'],
                'start_date' => $row['start_date'],
            ));
        }

        return array(
            'total' => count($resolvedRows),
            'imported' => $imported,
            'skipped' => $skipped,
            'failed' => $failed,
            'rows' => $outcomeRows,
        );
    }

    /**
     * @param array{status:string,resolved:array{student_id:int,route_id:int,vehicle_id:int,stop_id:int},start_date:string,transport_fee:float} $row
     * @return array{0:bool,1:string}
     */
    private function writeAssignment(array $row): array
    {
        $writeData = array(
            'fk_student_id' => $row['resolved']['student_id'],
            'fk_route_id' => $row['resolved']['route_id'],
            'vehicle_id' => $row['resolved']['vehicle_id'],
            'stop_id' => $row['resolved']['stop_id'],
            'start_date' => $row['start_date'],
            'rootCost' => $row['transport_fee'],
            'status' => 'Active',
        );

        try {
            if ($row['status'] === 'Duplicate') {
                $result = $this->transportModel->upsertStudentTransportAssignment($writeData);
                return $result === false
                    ? array(false, 'Unable to update this row due to a server error.')
                    : array(true, 'Updated the existing transport assignment.');
            }

            $result = $this->transportModel->insertTransportAssignmentIfAbsent($writeData);
            return $result['inserted']
                ? array(true, 'Transport assigned successfully.')
                : array(false, 'Student already has a transport assignment.');
        } catch (Throwable $throwable) {
            return array(false, 'Unable to process this row due to a server error.');
        }
    }

    /**
     * @param array<string,mixed> $row
     */
    private function withImportOutcome(array $row, string $status, string $message): array
    {
        $row['status'] = $status;
        $row['message'] = $message;
        return $row;
    }

    /**
     * @param array<int,array<string,mixed>> $resolvedRows
     */
    private function buildFailedBatchResult(array $resolvedRows): array
    {
        $rows = array();
        foreach ($resolvedRows as $row) {
            $rows[] = $this->withImportOutcome($row, 'Failed', 'Import batch was rolled back due to a server error.');
        }

        return array(
            'total' => count($resolvedRows),
            'imported' => 0,
            'skipped' => 0,
            'failed' => count($resolvedRows),
            'rows' => $rows,
        );
    }

    /**
     * One query each for routes/vehicles/stops/vehicle-route pairs for the
     * whole branch, so resolveRow() never issues a query per Excel row
     * (large-file handling).
     *
     * @return array<string,mixed>
     */
    private function preloadLookups($branchID): array
    {
        $routesByTitle = array();
        foreach ($this->transportModel->getRoutesForBranch($branchID) as $route) {
            $key = mb_strtolower(trim($route['route_title']));
            $routesByTitle[$key][] = (int) $route['id'];
        }

        $vehiclesByNo = array();
        $vehiclesByModel = array();
        foreach ($this->transportModel->getVehiclesForBranch($branchID) as $vehicle) {
            $id = (int) $vehicle['id'];
            if (trim((string) $vehicle['vehicle_no']) !== '') {
                $vehiclesByNo[mb_strtolower(trim($vehicle['vehicle_no']))][] = $id;
            }
            if (trim((string) $vehicle['vehicle_model']) !== '') {
                $vehiclesByModel[mb_strtolower(trim($vehicle['vehicle_model']))][] = $id;
            }
        }

        $stopsByRouteAndName = array();
        $stopsAnywhereByName = array();
        foreach ($this->transportModel->getStopsWithRouteForBranch($branchID) as $stop) {
            $routeId = (int) $stop['fk_route_id'];
            $key = mb_strtolower(trim($stop['stop_name']));
            $stopsByRouteAndName[$routeId][$key] = (int) $stop['id'];
            $stopsAnywhereByName[$key][] = $routeId;
        }

        $vehicleRouteSet = array();
        foreach ($this->transportModel->getVehicleRouteAssignmentsForBranch($branchID) as $pair) {
            $vehicleRouteSet[$pair['route_id'] . ':' . $pair['vehicle_id']] = true;
        }

        return array(
            'routesByTitle' => $routesByTitle,
            'vehiclesByNo' => $vehiclesByNo,
            'vehiclesByModel' => $vehiclesByModel,
            'stopsByRouteAndName' => $stopsByRouteAndName,
            'stopsAnywhereByName' => $stopsAnywhereByName,
            'vehicleRouteSet' => $vehicleRouteSet,
        );
    }

    /**
     * @param array<string,mixed> $raw
     * @param array<string,mixed> $lookups
     * @param array<int,array{id:int,full_name:string}> $studentMap
     * @param array<int,array<string,mixed>> $existingAssignments
     * @param int[] $seenStudentIds
     */
    private function resolveRow(array $raw, int $rowNumber, array $lookups, array $studentMap, array $existingAssignments, array &$seenStudentIds): array
    {
        $studentIdRaw = trim((string) ($raw['student_id'] ?? ''));
        $firstName = trim((string) ($raw['first_name'] ?? ''));
        $lastName = trim((string) ($raw['last_name'] ?? ''));
        $routeText = trim((string) ($raw['route'] ?? ''));
        $vehicleText = trim((string) ($raw['vehicle'] ?? ''));
        $stopText = trim((string) ($raw['stop'] ?? ''));
        $startDateRaw = $raw['start_date'] ?? '';
        $feeRaw = $raw['transport_fee'] ?? '';
        $classLabel = trim((string) ($raw['class'] ?? ''));
        $sectionLabel = trim((string) ($raw['section'] ?? ''));

        $base = array(
            'row' => $rowNumber,
            'student_id' => $studentIdRaw,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'student_name_system' => null,
            'route' => $routeText,
            'vehicle' => $vehicleText,
            'stop' => $stopText,
            'start_date' => is_scalar($startDateRaw) ? (string) $startDateRaw : '',
            'transport_fee' => null,
            'class' => $classLabel,
            'section' => $sectionLabel,
            'resolved' => array('student_id' => null, 'route_id' => null, 'vehicle_id' => null, 'stop_id' => null),
            'existing_assignment' => null,
        );

        $missing = array();
        foreach (array('student_id' => $studentIdRaw, 'route' => $routeText, 'vehicle' => $vehicleText, 'stop' => $stopText) as $label => $value) {
            if ($value === '') {
                $missing[] = $label;
            }
        }
        if ($startDateRaw === null || trim((string) $startDateRaw) === '') {
            $missing[] = 'start_date';
        }
        if ($feeRaw === null || trim((string) $feeRaw) === '') {
            $missing[] = 'transport_fee';
        }
        if (!empty($missing)) {
            return array_merge($base, array('status' => 'Invalid', 'message' => 'Missing required field(s): ' . implode(', ', $missing)));
        }

        if (!is_numeric($studentIdRaw)) {
            return array_merge($base, array('status' => 'Invalid', 'message' => 'Invalid student_id value.'));
        }
        $studentId = (int) $studentIdRaw;
        $base['student_id'] = $studentId;

        $normalizedDate = $this->normalizeDate($startDateRaw);
        if ($normalizedDate === null) {
            return array_merge($base, array('status' => 'Invalid', 'message' => 'Invalid Start Date. Use DD-MM-YYYY.'));
        }
        $base['start_date'] = $normalizedDate;

        if (!is_numeric($feeRaw) || (float) $feeRaw < 0) {
            return array_merge($base, array('status' => 'Invalid', 'message' => 'Invalid Transport Fee value.'));
        }
        $base['transport_fee'] = (float) $feeRaw;

        if (in_array($studentId, $seenStudentIds, true)) {
            return array_merge($base, array('status' => 'Invalid', 'message' => 'Duplicate row for this student_id in the uploaded file.'));
        }
        $seenStudentIds[] = $studentId;

        // student_id (students.id) is the only identifier ever used here -
        // first_name/last_name/Class/Section above are carried through only
        // for display and are never consulted to find or confirm a student.
        $student = $studentMap[$studentId] ?? null;
        if ($student === null) {
            return array_merge($base, array('status' => 'Invalid', 'message' => 'Student ID ' . $studentId . ' does not exist.'));
        }
        $base['resolved']['student_id'] = $studentId;
        $base['student_name_system'] = $student['full_name'];

        $route = $this->resolveRoute($lookups, $routeText);
        if ($route['error'] !== null) {
            return array_merge($base, array('status' => 'Invalid', 'message' => $route['error']));
        }
        $base['resolved']['route_id'] = $route['id'];

        $vehicle = $this->resolveVehicle($lookups, $vehicleText);
        if ($vehicle['error'] !== null) {
            return array_merge($base, array('status' => 'Invalid', 'message' => $vehicle['error']));
        }
        $base['resolved']['vehicle_id'] = $vehicle['id'];

        $stop = $this->resolveStop($lookups, $route['id'], $stopText);
        if ($stop['error'] !== null) {
            return array_merge($base, array('status' => 'Invalid', 'message' => $stop['error']));
        }
        $base['resolved']['stop_id'] = $stop['id'];

        if (!isset($lookups['vehicleRouteSet'][$route['id'] . ':' . $vehicle['id']])) {
            return array_merge($base, array('status' => 'Invalid', 'message' => 'Vehicle "' . $vehicleText . '" is not assigned to Route "' . $routeText . '".'));
        }

        $existing = $existingAssignments[$studentId] ?? null;
        if ($existing !== null) {
            $base['existing_assignment'] = $existing;
            return array_merge($base, array('status' => 'Duplicate', 'message' => 'Student already has a transport assignment.'));
        }

        return array_merge($base, array('status' => 'Valid', 'message' => 'Ready to import.'));
    }

    /**
     * @param array<string,mixed> $lookups
     * @return array{id:?int,error:?string}
     */
    private function resolveRoute(array $lookups, string $text): array
    {
        $matches = $lookups['routesByTitle'][mb_strtolower($text)] ?? array();
        if (count($matches) === 0) {
            return array('id' => null, 'error' => 'Route not found: "' . $text . '".');
        }
        if (count($matches) > 1) {
            return array('id' => null, 'error' => 'Multiple routes are named "' . $text . '" for this branch; route names must be unique.');
        }
        return array('id' => $matches[0], 'error' => null);
    }

    /**
     * Matches the Vehicle column against either vehicle_no (registration
     * number) or vehicle_model (display name) so admins can fill in
     * whichever one they recognise, per req. #3's "Vehicle" column.
     *
     * @param array<string,mixed> $lookups
     * @return array{id:?int,error:?string}
     */
    private function resolveVehicle(array $lookups, string $text): array
    {
        $key = mb_strtolower($text);
        $byNo = $lookups['vehiclesByNo'][$key] ?? array();
        if (count($byNo) === 1) {
            return array('id' => $byNo[0], 'error' => null);
        }
        if (count($byNo) > 1) {
            return array('id' => null, 'error' => 'Multiple vehicles match "' . $text . '"; use the exact Vehicle No instead.');
        }

        $byModel = $lookups['vehiclesByModel'][$key] ?? array();
        if (count($byModel) === 1) {
            return array('id' => $byModel[0], 'error' => null);
        }
        if (count($byModel) > 1) {
            return array('id' => null, 'error' => 'Multiple vehicles match "' . $text . '"; use the exact Vehicle No instead.');
        }

        return array('id' => null, 'error' => 'Vehicle not found: "' . $text . '".');
    }

    /**
     * @param array<string,mixed> $lookups
     * @return array{id:?int,error:?string}
     */
    private function resolveStop(array $lookups, ?int $routeId, string $text): array
    {
        if ($routeId === null) {
            return array('id' => null, 'error' => 'Stop cannot be checked without a valid Route.');
        }

        $key = mb_strtolower($text);
        $stopId = $lookups['stopsByRouteAndName'][$routeId][$key] ?? null;
        if ($stopId !== null) {
            return array('id' => $stopId, 'error' => null);
        }

        if (!empty($lookups['stopsAnywhereByName'][$key] ?? array())) {
            return array('id' => null, 'error' => 'Stop "' . $text . '" does not belong to the selected route.');
        }

        return array('id' => null, 'error' => 'Stop not found: "' . $text . '".');
    }

    /**
     * Accepts an Excel serial date (real date cell) or a DD-MM-YYYY /
     * YYYY-MM-DD string, since the human-readable template documents
     * DD-MM-YYYY (req. #1's example) but a real Excel date cell serialises
     * as a number.
     */
    private function normalizeDate($value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_numeric($value)) {
            $formatted = PHPExcel_Style_NumberFormat::toFormattedString($value, 'YYYY-MM-DD');
            return $this->matchesDateFormat($formatted, 'Y-m-d') ? $formatted : null;
        }

        $stringValue = trim((string) $value);
        foreach (array('Y-m-d', 'd-m-Y', 'd/m/Y') as $format) {
            if ($this->matchesDateFormat($stringValue, $format)) {
                return DateTime::createFromFormat($format, $stringValue)->format('Y-m-d');
            }
        }

        return null;
    }

    private function matchesDateFormat(string $value, string $format): bool
    {
        $dateTime = DateTime::createFromFormat($format, $value);
        return $dateTime !== false && $dateTime->format($format) === $value;
    }

    /**
     * Ported unchanged from TransportBulkUpload::sendBulkTransportNotification()
     * (which now delegates here) so the ID-based and human-readable bulk
     * upload endpoints send the exact same notification, defined once.
     *
     * @param array{student_id:int,rootCost:float,start_date:string} $normalizedRow
     */
    public function notifyTransportAssignment($branchID, array $normalizedRow): void
    {
        // pushnotificationCommunicationNew() (application/helpers/notification_helper.php)
        // foreach()es its device-token argument, but getpushNotificationStudentTransportAndNameById()
        // can return a single device_token string instead of an array - a
        // pre-existing mismatch between the helper and this model, unrelated to
        // this feature. This app runs with display_errors=1, so the resulting
        // PHP Warning would otherwise be echoed as HTML into the middle of the
        // JSON response for whichever row triggers it. A notification failure
        // is already meant to be invisible to the caller (see the docblock
        // above and the try/catch below) - this closes the same gap for a
        // non-exception diagnostic, without touching the shared helper.
        $previousHandler = set_error_handler(static function (int $severity): bool {
            return true;
        });

        try {
            $studentToken = $this->notificationModel->getpushNotificationStudentTransportAndNameById($branchID, $normalizedRow['student_id'], false);
            if (count($studentToken) === 0) {
                return;
            }

            $branchName = $this->branchModel->getBranchDetails($branchID);
            $title = "Transport Assiged";
            $stopName = $studentToken[0]['stop_name'];
            $routeTitle = $studentToken[0]['route_title'];
            $studentName = $studentToken[0]['full_name'];
            $routeCost = $normalizedRow['rootCost'];
            $startDate = $normalizedRow['start_date'];

            $message = "Dear Parents,\n\nThis is to inform you that your ward, $studentName, has been assigned to the route vehicle \"$routeTitle\" for our school transportation. The assigned stop is \"$stopName\". The route cost for this assignment is $routeCost. Your student will start using this transportation service from $startDate.\n\nThank you.\n\nSincerely,\n";
            $message .= $branchName[0]['branch_name'] ? $branchName[0]['branch_name'] : "Principal";

            if (trim((string) $studentToken[0]['device_token']) !== '') {
                pushnotificationCommunicationNew($title, $message, $studentToken[0]['device_token'], 'NoticeBoard', $branchID);

                $notificationData = array(
                    "student_id" => $normalizedRow['student_id'],
                    "fk_branchID" => $branchID,
                    "type" => 'student',
                    "message" => $message,
                    "title" => $title,
                );
                $this->commonModel->data_insert('notification_table', $notificationData);
            }

            $this->notifyTransportWhatsApp((int) $branchID, (int) $normalizedRow['student_id'], $title, $message);
        } catch (Throwable $throwable) {
            log_message('error', '[TransportBulkAssignService] notify failed: ' . $throwable->getMessage());
        } finally {
            if ($previousHandler !== null) {
                set_error_handler($previousHandler);
            } else {
                restore_error_handler();
            }
        }
    }

    /**
     * WhatsApp copy of the assignment notice for the parent (WhatsApp add-on
     * only); isolated so a WhatsApp problem never affects the push above.
     */
    private function notifyTransportWhatsApp(int $branchID, int $studentID, string $title, string $message): void
    {
        try {
            $ci = &get_instance();
            $ci->load->library('WhatsAppNotificationQueue');
            $ci->whatsappnotificationqueue->dispatch(
                $branchID,
                'transport',
                $title,
                $message,
                ['type' => 'student_ids', 'ids' => [$studentID]],
                ['module' => 'transport']
            );
        } catch (Throwable $throwable) {
            log_message('error', '[TransportBulkAssignService] WhatsApp notify failed: ' . $throwable->getMessage());
        }
    }
}
