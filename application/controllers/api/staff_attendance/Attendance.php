<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Attendance CRUD + biometric processing entrypoint.
 * branch_id is always taken from the authenticated token, never trusted
 * from the request body.
 */
class Attendance extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('AttendanceService');
        $this->load->model('StaffAttendanceModel');
        $this->load->model('CommonModel');
    }

    public function list()
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $page = max(1, (int) $this->input->get('page'));
        $limit = max(1, (int) ($this->input->get('limit') ?: 25));
        $offset = ($page - 1) * $limit;

        $date = $this->input->get('date');
        $fromDate = $this->input->get('from_date');
        $toDate = $this->input->get('to_date');

        $filters = [
            'staff_id'        => $this->input->get('staff_id'),
            'date'            => $date,
            'from_date'       => $fromDate,
            'to_date'         => $toDate,
            'attendance_type' => $this->input->get('attendance_type'),
            'shift_id'        => $this->input->get('shift_id')
        ];

        if (!empty($date) && empty($fromDate) && empty($toDate)) {
            if (strtotime($date) === false) {
                $this->response(422, 'Validation failed.', null, [['field' => 'date', 'message' => 'Invalid date format, expected YYYY-MM-DD.']]);

                return;
            }

            $result = $this->getAllStaffAttendanceForDate($branchID, $date, $filters, $limit, $offset);
        } else {
            $result = $this->StaffAttendanceModel->getPaginated($branchID, $filters, $limit, $offset);
        }

        $this->response(200, 'Attendance fetched successfully.', [
            'items'      => $result['items'],
            'pagination' => $this->paginationMeta($result['total'], $page, $limit)
        ], []);
    }
    public function attendenceType()
    {
        $this->validateRequest('GET');
        $this->getJwtData();
        $data = $this->CommonModel->commonDropdown('attendence_type', [], 'id  as value,type as label ');
        echo json_encode($data);
    }

    /**
     * Staff-anchored variant of list(): every active staff member appears
     * for the date, even without a staff_attendance row. Missing rows are
     * classified through AttendanceService::calculateAttendanceStatus() -
     * the same logic process() uses - so leave/holiday/weekoff staff are
     * reported correctly and only truly unaccounted staff default to Absent.
     *
     * @param array<string,mixed> $filters
     * @return array{items: array<int,array<string,mixed>>, total: int}
     */
    private function getAllStaffAttendanceForDate(int $branchID, string $date, array $filters, int $limit, int $offset): array
    {
        $result = $this->StaffAttendanceModel->getPaginatedByStaffForDate($branchID, $date, $filters, $limit, $offset);

        foreach ($result['items'] as &$item) {
            if ($item['id'] !== null) {
                continue;
            }

            $classification = $this->attendanceservice->calculateAttendanceStatus((int) $item['staff_id'], $branchID, $date);

            // "No Record" only distinguishes today/future in the shared
            // resolver (used by POST /attendance/process to avoid writing a
            // premature Absent) - this read-only list has no such concern,
            // so it collapses to Absent here, same as
            // AttendanceReport::daily() and Attendance::absent().
            $statusLabel = $classification['status_label'] === 'No Record' ? 'Absent' : $classification['status_label'];

            $item['date'] = $date;
            $item['staff_attendance_type_id'] = $classification['attendance_type_id'];
            $item['attendance_type_label'] = $statusLabel;
        }
        unset($item);

        return $result;
    }

    /**
     * Paginated Absent-only list for a date. Candidates are staff with no
     * staff_attendance row at all (getStaffWithoutAttendanceForDate());
     * each is run through the same AttendanceService::calculateAttendanceStatus()
     * resolver as list()/process() so Leave/Holiday/Week Off staff are
     * excluded and only genuinely unaccounted staff remain. Classification
     * has to happen before the page can be sliced - see
     * StaffAttendanceModel::getStaffWithoutAttendanceForDate() docblock.
     */
    public function absent()
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $page = max(1, (int) $this->input->get('page'));
        $limit = max(1, (int) ($this->input->get('limit') ?: 25));
        $offset = ($page - 1) * $limit;

        $date = $this->input->get('date') ?: date('Y-m-d');

        if (strtotime($date) === false) {
            $this->response(422, 'Validation failed.', null, [['field' => 'date', 'message' => 'Invalid date format, expected YYYY-MM-DD.']]);

            return;
        }

        $filters = [
            'staff_id' => $this->input->get('staff_id'),
            'shift_id' => $this->input->get('shift_id')
        ];

        $result = $this->getAbsentStaffForDate($branchID, $date, $filters, $limit, $offset);

        $this->response(200, 'Absent attendance fetched successfully.', [
            'items'      => $result['items'],
            'pagination' => $this->paginationMeta($result['total'], $page, $limit)
        ], []);
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{items: array<int,array<string,mixed>>, total: int}
     */
    private function getAbsentStaffForDate(int $branchID, string $date, array $filters, int $limit, int $offset): array
    {
        $candidates = $this->StaffAttendanceModel->getStaffWithoutAttendanceForDate($branchID, $date, $filters);

        $absentees = [];
        foreach ($candidates as $row) {
            $classification = $this->attendanceservice->calculateAttendanceStatus((int) $row['staff_id'], $branchID, $date);

            // "No Record" only distinguishes today/future in the shared
            // resolver (used by POST /attendance/process to avoid writing a
            // premature Absent) - this read-only list has no such concern,
            // so it collapses to Absent here, same as AttendanceReport::daily().
            $statusLabel = $classification['status_label'] === 'No Record' ? 'Absent' : $classification['status_label'];

            if ($statusLabel !== 'Absent') {
                continue;
            }

            $absentees[] = [
                'staff_id'    => (int) $row['staff_id'],
                'staff_name'  => trim($row['name'] . ' ' . $row['surname']),
                'employee_id' => $row['employee_id'],
                'designation' => $row['designation'],
                'shift_id'    => $row['shift_id'] !== null ? (int) $row['shift_id'] : null,
                'date'        => $date
            ];
        }

        return [
            'items' => array_slice($absentees, $offset, $limit),
            'total' => count($absentees)
        ];
    }

    public function byDate(string $date)
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        if (strtotime($date) === false) {
            $this->response(422, 'Validation failed.', null, [['field' => 'date', 'message' => 'Invalid date format, expected YYYY-MM-DD.']]);

            return;
        }

        $items = $this->StaffAttendanceModel->getByDate($branchID, $date);

        $this->response(200, 'Attendance fetched successfully.', ['items' => $items], []);
    }

    public function byStaff(string $staffId)
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];
        $staffId = (int) $staffId;

        if ($staffID !== '' && (int) $staffID !== $staffId) {
            $this->response(403, 'You may only view your own attendance.', null, [['field' => 'staff_id', 'message' => 'Ownership mismatch.']]);

            return;
        }

        $fromDate = $this->input->get('from_date');
        $toDate = $this->input->get('to_date');

        $items = $this->StaffAttendanceModel->getByStaff($branchID, $staffId, $fromDate, $toDate);

        $this->response(200, 'Attendance fetched successfully.', ['items' => $items], []);
    }

    public function process()
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        if (empty($params['staff_id']) || empty($params['date'])) {
            $this->response(422, 'Validation failed.', null, [
                ['field' => 'staff_id', 'message' => 'staff_id is required.'],
                ['field' => 'date', 'message' => 'date is required.']
            ]);

            return;
        }

        if (strtotime($params['date']) === false) {
            $this->response(422, 'Validation failed.', null, [['field' => 'date', 'message' => 'Invalid date format, expected YYYY-MM-DD.']]);

            return;
        }

        try {
            $result = $this->attendanceservice->processAttendance((int) $params['staff_id'], $branchID, $params['date']);
            $this->response(200, 'Attendance processed successfully.', $result, []);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, 'Validation failed.', null, [['field' => 'staff_id', 'message' => $exception->getMessage()]]);
        } catch (Throwable $throwable) {
            $this->logApiError('Attendance::process', uniqid('att_', true), $throwable);
            $this->response(500, 'Unable to process attendance.', null, [['field' => null, 'message' => 'Internal error.']]);
        }
    }

    /**
     * GET/PUT dispatched on REQUEST_METHOD - both act on the same URI
     * (/attendance/{id}), and CI3 routes by URI pattern only, so one
     * method must handle both verbs.
     */
    public function record(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $existing = $this->StaffAttendanceModel->findById($branchID, (int) $id);

        if (!$existing) {
            $this->response(404, 'Attendance record not found.', null, [['field' => 'id', 'message' => 'Not found for this branch.']]);

            return;
        }

        if ($method === 'GET') {
            $this->response(200, 'Attendance fetched successfully.', $existing, []);

            return;
        }

        if ($method === 'PUT') {
            $params = $this->validateRequest('PUT');
            $allowed = array_intersect_key($params, array_flip(['intime', 'outtime', 'remark']));

            $this->StaffAttendanceModel->updateRecord((int) $id, $allowed);

            try {
                $result = $this->attendanceservice->processAttendance((int) $existing['staff_id'], $branchID, $existing['date']);
                $this->response(200, 'Attendance updated successfully.', $result, []);
            } catch (Throwable $throwable) {
                $this->logApiError('Attendance::record', uniqid('att_', true), $throwable);
                $this->response(500, 'Attendance updated but reprocessing failed.', null, [['field' => null, 'message' => 'Internal error.']]);
            }

            return;
        }

        $this->response(400, BAD_REQUEST, null, [['field' => null, 'message' => 'Unsupported method.']]);
    }

    public function rebuildSummary()
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $errors = [];
        if (empty($params['staff_id'])) {
            $errors[] = ['field' => 'staff_id', 'message' => 'staff_id is required.'];
        }
        if (empty($params['month']) || (int) $params['month'] < 1 || (int) $params['month'] > 12) {
            $errors[] = ['field' => 'month', 'message' => 'month must be between 1 and 12.'];
        }
        if (empty($params['year'])) {
            $errors[] = ['field' => 'year', 'message' => 'year is required.'];
        }
        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);

            return;
        }

        $this->attendanceservice->rebuildAttendanceSummary(
            (int) $params['staff_id'],
            $branchID,
            (int) $params['month'],
            (int) $params['year']
        );

        $this->attendanceservice->calculatePenalties(
            (int) $params['staff_id'],
            $branchID,
            (int) $params['month'],
            (int) $params['year']
        );

        $this->response(200, 'Attendance summary rebuilt successfully.', [
            'staff_id' => (int) $params['staff_id'],
            'month'    => (int) $params['month'],
            'year'     => (int) $params['year']
        ], []);
    }
}
