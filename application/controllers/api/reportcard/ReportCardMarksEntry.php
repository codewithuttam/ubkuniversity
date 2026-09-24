<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Subject-wise marks entry for the Report Card Exam Management module.
 * Subjects/components come from ReportCardMarksEntryService, which
 * sources them from class_subjects and report_card_exam_subject_components
 * - never from marksheet_template.temp_json. See
 * ReportCardMarksEntryService's class doc for the full rationale.
 */
class ReportCardMarksEntry extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('reportcard/ReportCardMarksEntryService');
    }

    /**
     * GET /api/reportcard/ReportCardMarksEntry/structure/{examId}
     * Query params: class_id, section_id, subject_id
     */
    public function structure(int $examId): void
    {
        $params = $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $classId = (int) ($params['class_id'] ?? 0);
        $sectionId = (int) ($params['section_id'] ?? 0);
        $subjectId = (int) ($params['subject_id'] ?? 0);

        if ($classId <= 0 || $subjectId <= 0) {
            $this->response(422, 'Validation failed.', null, [
                ['field' => 'class_id', 'message' => 'class_id and subject_id are required.']
            ]);
            return;
        }

        try {
            $structure = $this->reportcardmarksentryservice->getEntryStructure($examId, $branchId, $classId, $sectionId, $subjectId);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardMarksEntry::structure', uniqid('rcme_', true), $throwable);
            $this->response(500, 'Unable to load marks entry structure.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Marks entry structure fetched successfully.', $structure, []);
    }

    /**
     * POST /api/reportcard/ReportCardMarksEntry/bulkSave/{examId}
     * Body: {class_id, section_id, subject_id, entries: [{student_id, marks: {component_id: value|null}}]}
     */
    public function bulkSave(int $examId): void
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $classId = (int) ($params['class_id'] ?? 0);
        $sectionId = (int) ($params['section_id'] ?? 0);
        $subjectId = (int) ($params['subject_id'] ?? 0);
        $entries = (array) ($params['entries'] ?? []);

        if ($classId <= 0 || $subjectId <= 0) {
            $this->response(422, 'Validation failed.', null, [
                ['field' => 'class_id', 'message' => 'class_id and subject_id are required.']
            ]);
            return;
        }

        try {
            $result = $this->reportcardmarksentryservice->bulkSaveMarks($examId, $branchId, $classId, $sectionId, $subjectId, $entries);
        } catch (ReportCardMarksValidationException $exception) {
            $this->response(422, 'Marks validation failed.', null, $exception->getErrors());
            return;
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardMarksEntry::bulkSave', uniqid('rcme_', true), $throwable);
            $this->response(500, 'Unable to save marks.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Marks saved successfully.', $result, []);
    }

    /**
     * POST /api/reportcard/ReportCardMarksEntry/saveStudent/{examId}/{studentId}
     * Body: {class_id, section_id, subject_id, marks: {component_id: value|null}}
     */
    public function saveStudent(int $examId, int $studentId): void
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $classId = (int) ($params['class_id'] ?? 0);
        $sectionId = (int) ($params['section_id'] ?? 0);
        $subjectId = (int) ($params['subject_id'] ?? 0);
        $marks = (array) ($params['marks'] ?? []);

        if ($classId <= 0 || $subjectId <= 0) {
            $this->response(422, 'Validation failed.', null, [
                ['field' => 'class_id', 'message' => 'class_id and subject_id are required.']
            ]);
            return;
        }

        try {
            $result = $this->reportcardmarksentryservice->saveStudentMarks(
                $examId,
                $branchId,
                $classId,
                $sectionId,
                $subjectId,
                $studentId,
                $marks
            );
        } catch (ReportCardMarksValidationException $exception) {
            $this->response(422, 'Marks validation failed.', null, $exception->getErrors());
            return;
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardMarksEntry::saveStudent', uniqid('rcme_', true), $throwable);
            $this->response(500, 'Unable to save marks.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Marks saved successfully.', $result, []);
    }

    /**
     * GET /api/reportcard/ReportCardMarksEntry/overallResult/{examId}/{studentId}
     * Query params: class_id, section_id
     */
    public function overallResult(int $examId, int $studentId): void
    {
        $params = $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchId = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        $classId = (int) ($params['class_id'] ?? 0);
        $sectionId = (int) ($params['section_id'] ?? 0);

        if ($classId <= 0) {
            $this->response(422, 'Validation failed.', null, [
                ['field' => 'class_id', 'message' => 'class_id is required.']
            ]);
            return;
        }

        try {
            $result = $this->reportcardmarksentryservice->calculateOverallResult($examId, $branchId, $classId, $sectionId, $studentId);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError('ReportCardMarksEntry::overallResult', uniqid('rcme_', true), $throwable);
            $this->response(500, 'Unable to calculate overall result.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, 'Overall result calculated successfully.', $result, []);
    }
}
