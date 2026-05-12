<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . '/core/MY_Controller.php';

/**
 * Timetable REST API.
 *
 * Endpoints:
 * - POST   /api/timetable/save
 * - GET    /api/timetable/class/{class_id}/section/{section_id}
 * - GET    /api/timetable/teacher/{teacher_id}
 * - DELETE /api/timetable/delete/{class_id}/{section_id}
 */
class Timetable extends MY_Controller
{
    /** @var TimetableService */
    private $service;

    public function __construct()
    {
        parent::__construct();
        $this->load->library('TimetableService');
        $this->service = $this->timetableservice;
    }

    /**
     * POST /api/timetable/save
     *
     * @return void
     */
    public function save()
    {
        $this->validateRequest('POST');
        $this->requireJwtData();

        try {
            $payload = $this->getJsonBody();
            if ($payload === array()) {
                $payload = (array) $this->input->post();
            }

            $result = $this->service->save((array) $payload);
            $this->response(200, $result['message'] ?? 'Timetable saved successfully', $result['data'] ?? array());
        } catch (ConflictException $exception) {
            $this->response(409, $exception->getMessage());
        } catch (ValidationException $exception) {
            $this->response(400, $exception->getMessage());
        } catch (Throwable $throwable) {
            $errorId = bin2hex(random_bytes(8));
            $this->logApiError('Timetable', $errorId, $throwable);
            $this->response(500, 'Internal server error (' . $errorId . ')');
        }
    }

    /**
     * GET /api/timetable/class/{class_id}/section/{section_id}
     *
     * @param mixed $classId
     * @param mixed $sectionId
     * @return void
     */
    public function classTimetable($classId = null, $sectionId = null)
    {
        $this->validateRequest('GET');
        $this->requireJwtData();

        try {
            if (!is_numeric($classId) || !is_numeric($sectionId) || (int) $classId <= 0 || (int) $sectionId <= 0) {
                $this->response(400, 'Invalid class_id or section_id');
            }

            $result = $this->service->getClassTimetable((int) $classId, (int) $sectionId);
            $this->response(200, $result['message'] ?? 'Timetable fetched successfully', $result['data'] ?? array());
        } catch (Throwable $throwable) {
            $errorId = bin2hex(random_bytes(8));
            $this->logApiError('Timetable', $errorId, $throwable);
            $this->response(500, 'Internal server error (' . $errorId . ')');
        }
    }

    /**
     * GET /api/timetable/teacher/{teacher_id}
     *
     * @param mixed $teacherId
     * @return void
     */
    public function teacherTimetable($teacherId = null)
    {
        $this->validateRequest('GET');
        $this->requireJwtData();

        try {
            if (!is_numeric($teacherId) || (int) $teacherId <= 0) {
                $this->response(400, 'Invalid teacher_id');
            }

            $result = $this->service->getTeacherTimetable((int) $teacherId);
            $this->response(200, $result['message'] ?? 'Timetable fetched successfully', $result['data'] ?? array());
        } catch (ValidationException $exception) {
            $this->response(400, $exception->getMessage());
        } catch (Throwable $throwable) {
            $errorId = bin2hex(random_bytes(8));
            $this->logApiError('Timetable', $errorId, $throwable);
            $this->response(500, 'Internal server error (' . $errorId . ')');
        }
    }

    /**
     * DELETE /api/timetable/delete/{class_id}/{section_id}
     *
     * @param mixed $classId
     * @param mixed $sectionId
     * @return void
     */
    public function deleteTimetable($classId = null, $sectionId = null)
    {
        $this->validateRequest('DELETE');
        $this->requireJwtData();

        try {
            if (!is_numeric($classId) || !is_numeric($sectionId)) {
                $this->response(400, 'Invalid class_id or section_id');
            }

            $result = $this->service->deleteTimetable((int) $classId, (int) $sectionId);
            $this->response(200, $result['message'] ?? 'Timetable deleted successfully', $result['data'] ?? array());
        } catch (ValidationException $exception) {
            $this->response(400, $exception->getMessage());
        } catch (Throwable $throwable) {
            $errorId = bin2hex(random_bytes(8));
            $this->logApiError('Timetable', $errorId, $throwable);
            $this->response(500, 'Internal server error (' . $errorId . ')');
        }
    }
}
