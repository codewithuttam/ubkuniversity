<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Report Card Exam Management - subject-wise configuration (which
 * class_subjects apply, and which components/full-marks/weightage
 * apply to each) plus template selection and template-column ->
 * component mapping (writes into the existing report_card_column_sources
 * table the frozen generation engine already reads).
 */
class ReportCardExamMapping extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('reportcard/ReportCardExamConfigurationService');
        $this->load->library('reportcard/ReportCardTemplateMappingService');
        $this->load->library('reportcard/ReportCardExamGroupMappingService');
    }

    public function subjects(int $examId, int $classId): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        try {
            $subjects = $this->reportcardexamconfigurationservice->listSubjects($examId, $branchId, $classId);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        }

        $this->response(200, 'Subjects fetched successfully.', $subjects, []);
    }

    public function saveSubjects(int $examId, int $classId): void
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $subjects = (array) ($params['subjects'] ?? []);
        if ($subjects === []) {
            $this->response(422, 'Validation failed.', null, [['field' => 'subjects', 'message' => 'subjects is required.']]);
            return;
        }

        try {
            $result = $this->reportcardexamconfigurationservice->saveSubjects($examId, $branchId, $classId, $subjects);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardExamMapping::saveSubjects', uniqid('rcem_', true), $throwable);
            $this->response(500, 'Unable to save subjects.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Subjects saved successfully.', $result, []);
    }

    public function saveSubjectComponents(int $examId, int $classId, int $subjectId): void
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $components = (array) ($params['components'] ?? []);
        if ($components === []) {
            $this->response(422, 'Validation failed.', null, [['field' => 'components', 'message' => 'components is required.']]);
            return;
        }

        try {
            $result = $this->reportcardexamconfigurationservice->saveSubjectComponents($examId, $branchId, $classId, $subjectId, $components);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardExamMapping::saveSubjectComponents', uniqid('rcem_', true), $throwable);
            $this->response(500, 'Unable to save subject components.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Subject components saved successfully.', $result, []);
    }

    public function templateColumns(int $examId, int $classId): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        try {
            $result = $this->reportcardtemplatemappingservice->templateColumns($examId, $branchId, $classId);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => 'class_id', 'message' => $exception->getMessage()]]);
            return;
        }

        $this->response(200, 'Template columns fetched successfully.', $result, []);
    }

    public function saveTemplateMapping(int $examId, int $classId): void
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $mappings = (array) ($params['mappings'] ?? []);
        if ($mappings === []) {
            $this->response(422, 'Validation failed.', null, [['field' => 'mappings', 'message' => 'mappings is required.']]);
            return;
        }

        try {
            $result = $this->reportcardtemplatemappingservice->saveTemplateMapping($examId, $branchId, $classId, $mappings);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardExamMapping::saveTemplateMapping', uniqid('rcem_', true), $throwable);
            $this->response(500, 'Unable to save template mapping.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Template mapping saved successfully.', $result, []);
    }

    public function availableSourceExams(int $examId, string $groupId): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        try {
            $result = $this->reportcardexamgroupmappingservice->availableSourceExams($examId, $branchId, $groupId);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        }

        $this->response(200, 'Available source exams fetched successfully.', $result, []);
    }

    public function groupMapping(int $examId): void
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        try {
            $result = $this->reportcardexamgroupmappingservice->getGroupMapping($examId, $branchId);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        }

        $this->response(200, 'Report card group mapping fetched successfully.', $result, []);
    }

    public function saveGroupMapping(int $examId): void
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $groups = (array) ($params['groups'] ?? []);
        if ($groups === []) {
            $this->response(422, 'Validation failed.', null, [['field' => 'groups', 'message' => 'groups is required.']]);
            return;
        }

        try {
            $result = $this->reportcardexamgroupmappingservice->saveGroupMapping($examId, $branchId, $groups);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardExamMapping::saveGroupMapping', uniqid('rcegm_', true), $throwable);
            $this->response(500, 'Unable to save report card group mapping.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Report card group mapping saved successfully.', $result, []);
    }
}
