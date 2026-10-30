<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Report Card Exam Management - exam CRUD, class attach/detach, and the
 * draft -> configured -> ready -> published -> locked lifecycle. This
 * is a self-contained module that prepares inputs for the existing,
 * unmodified Report Card Generation engine (ReportCardGenerate and
 * friends) - it does not reuse the old Exam Module's controllers,
 * models, or business logic. See LegacyExamRepository for the one
 * narrow compatibility touchpoint into old-Exam-module tables.
 */
class ReportCardExam extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('reportcard/ReportCardExamService');
        $this->load->library('reportcard/ReportCardExamValidationService');
        $this->load->library('reportcard/ReportCardReadinessService');
    }

    public function create(): void
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $createdBy = (string) $jwtData['ID'];
        $activeSession = (int) ($jwtData['active_session'] ?? 0);

        $errors = $this->reportcardexamvalidationservice->validateExamPayload($params, true);
        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);
            return;
        }

        $sessionId = !empty($params['session_id']) ? (int) $params['session_id'] : $activeSession;

        try {
            $exam = $this->reportcardexamservice->create($branchId, $sessionId, $createdBy, $params);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardExam::create', uniqid('rce_', true), $throwable);
            $this->response(500, 'Unable to create report card exam.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Report card exam created successfully.', $exam, []);
    }

    public function list(): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $page = max(1, (int) $this->input->get('page'));
        $limit = max(1, (int) ($this->input->get('per_page') ?: 20));
        $filters = [
            'session_id' => $jwtData['active_session'],
            'status' => $this->input->get('status')
        ];

        $result = $this->reportcardexamservice->list($branchId, $filters, $page, $limit);

        $this->response(200, 'Report card exams fetched successfully.', [
            'items' => $result['data'],
            'pagination' => $result['pagination']
        ], []);
    }

    public function detail(int $id): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchId = (int) $jwtData['branchID'];

        try {
            $exam = $this->reportcardexamservice->detail($id, $branchId);
        } catch (InvalidArgumentException $exception) {
            $this->response(404, $exception->getMessage(), null, [['field' => 'id', 'message' => $exception->getMessage()]]);
            return;
        }

        $this->response(200, 'Report card exam fetched successfully.', $exam, []);
    }

    public function update(int $id): void
    {
        $params = $this->validateRequest('PUT');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $errors = $this->reportcardexamvalidationservice->validateExamPayload($params, false);
        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);
            return;
        }

        try {
            $exam = $this->reportcardexamservice->update($id, $branchId, $params);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardExam::update', uniqid('rce_', true), $throwable);
            $this->response(500, 'Unable to update report card exam.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Report card exam updated successfully.', $exam, []);
    }

    public function delete(int $id): void
    {
        $this->validateRequest('DELETE');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        try {
            $this->reportcardexamservice->delete($id, $branchId);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardExam::delete', uniqid('rce_', true), $throwable);
            $this->response(500, 'Unable to delete report card exam.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Report card exam deleted successfully.', null, []);
    }

    public function attachClasses(int $id): void
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->getJwtData();
        $branchId = (int) $jwtData['branchID'];

        $classIds = array_map('intval', (array) ($params['class_ids'] ?? []));
        if ($classIds === []) {
            $this->response(422, 'Validation failed.', null, [['field' => 'class_ids', 'message' => 'class_ids is required.']]);
            return;
        }

        try {
            $classes = $this->reportcardexamservice->attachClasses($id, $branchId, $classIds);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardExam::attachClasses', uniqid('rce_', true), $throwable);
            $this->response(500, 'Unable to attach classes.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, $this->institutionWord('class', true) . ' attached successfully.', $classes, []);
    }

    public function detachClass(int $id, int $classId): void
    {
        $this->validateRequest('DELETE');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        try {
            $removed = $this->reportcardexamservice->detachClass($id, $branchId, $classId);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardExam::detachClass', uniqid('rce_', true), $throwable);
            $this->response(500, 'Unable to detach class.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        if (!$removed) {
            $this->response(404, $this->institutionWord('class') . ' was not attached to this exam.', null, [['field' => 'class_id', 'message' => 'Not found.']]);
            return;
        }

        $this->response(200, $this->institutionWord('class') . ' detached successfully.', null, []);
    }

    public function readiness(int $id): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        try {
            $result = $this->reportcardreadinessservice->check($id, $branchId);
        } catch (InvalidArgumentException $exception) {
            $this->response(404, $exception->getMessage(), null, [['field' => 'id', 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardExam::readiness', uniqid('rce_', true), $throwable);
            $this->response(500, 'Unable to run readiness check.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Readiness check complete.', $result, []);
    }

    public function publish(int $id): void
    {
        $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        try {
            $exam = $this->reportcardexamservice->publish($id, $branchId);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        }

        $this->response(200, 'Report card exam published successfully.', $exam, []);
    }

    public function lock(int $id): void
    {
        $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        try {
            $exam = $this->reportcardexamservice->lock($id, $branchId);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        }

        $this->response(200, 'Report card exam locked successfully.', $exam, []);
    }
}
