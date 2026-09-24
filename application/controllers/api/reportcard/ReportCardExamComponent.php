<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Report Card Exam Management - exam component (Class Test / Theory /
 * Practical / ...) CRUD. See report_card_exam_components' schema
 * comment: a component's raw_field is one of the six fixed
 * exam_type_marks slots report_card_column_sources already knows how
 * to read.
 */
class ReportCardExamComponent extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('reportcard/ReportCardExamComponentService');
        $this->load->library('reportcard/ReportCardExamValidationService');
    }

    public function create(int $examId): void
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $errors = $this->reportcardexamvalidationservice->validateComponentPayload($params);
        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);
            return;
        }

        try {
            $component = $this->reportcardexamcomponentservice->create($examId, $branchId, $params);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardExamComponent::create', uniqid('rcec_', true), $throwable);
            $this->response(500, 'Unable to create component.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Component created successfully.', $component, []);
    }

    public function update(int $examId, int $componentId): void
    {
        $params = $this->validateRequest('PUT');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $errors = $this->reportcardexamvalidationservice->validateComponentPayload($params);
        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);
            return;
        }

        try {
            $component = $this->reportcardexamcomponentservice->update($componentId, $examId, $branchId, $params);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardExamComponent::update', uniqid('rcec_', true), $throwable);
            $this->response(500, 'Unable to update component.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Component updated successfully.', $component, []);
    }

    public function delete(int $examId, int $componentId): void
    {
        $this->validateRequest('DELETE');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        try {
            $this->reportcardexamcomponentservice->delete($componentId, $examId, $branchId);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardExamComponent::delete', uniqid('rcec_', true), $throwable);
            $this->response(500, 'Unable to delete component.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Component deleted successfully.', null, []);
    }

    public function list(int $examId): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        try {
            $components = $this->reportcardexamcomponentservice->list($examId, $branchId);
        } catch (InvalidArgumentException $exception) {
            $this->response(404, $exception->getMessage(), null, [['field' => 'exam_id', 'message' => $exception->getMessage()]]);
            return;
        }

        $this->response(200, 'Components fetched successfully.', $components, []);
    }
}
