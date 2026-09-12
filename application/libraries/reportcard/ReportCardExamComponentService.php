<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Component (Class Test / Theory / Practical / ...) CRUD orchestration.
 * A component's raw_field is one of the six fixed exam_type_marks
 * columns report_card_column_sources already knows how to read - see
 * report_card_exam_components' schema comment.
 */
class ReportCardExamComponentService
{
    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('reportcard/ReportCardExamComponentModel', 'ReportCardExamComponentModel');
        $this->ci->load->library('reportcard/ReportCardExamValidationService');
        $this->ci->load->library('reportcard/ReportCardExamService');
    }

    /**
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    public function create(int $examId, int $branchId, array $params): array
    {
        $exam = $this->ci->reportcardexamservice->requireExam($examId, $branchId);
        $this->ci->reportcardexamservice->ensureEditable($exam);

        $code = trim((string) $params['code']);
        $rawField = (string) ($params['raw_field'] ?? '');

        if ($this->ci->ReportCardExamComponentModel->codeExists($examId, $code)) {
            throw new InvalidArgumentException(sprintf('Component code "%s" already exists for this exam.', $code));
        }

        if ($this->ci->ReportCardExamComponentModel->rawFieldExists($examId, $rawField)) {
            throw new InvalidArgumentException(sprintf(
                'This exam already has a component using the "%s" mark slot. Each slot can only be used once per exam.',
                $rawField
            ));
        }

        $componentId = $this->ci->ReportCardExamComponentModel->create([
            'fk_report_card_exam_id' => $examId,
            'name' => trim((string) $params['name']),
            'code' => $code,
            'raw_field' => $rawField,
            'full_marks' => (float) $params['full_marks'],
            'weightage' => (float) $params['weightage'],
            'pass_marks' => isset($params['pass_marks']) && $params['pass_marks'] !== '' ? (float) $params['pass_marks'] : null,
            'sort_order' => isset($params['sort_order']) ? (int) $params['sort_order'] : 0,
            'status' => 'active'
        ]);

        $this->ci->reportcardexamservice->recomputeConfiguredStatus($examId, $branchId);

        return $this->ci->ReportCardExamComponentModel->find($componentId, $examId);
    }

    /**
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    public function update(int $componentId, int $examId, int $branchId, array $params): array
    {
        $exam = $this->ci->reportcardexamservice->requireExam($examId, $branchId);
        $this->ci->reportcardexamservice->ensureEditable($exam);

        $existing = $this->ci->ReportCardExamComponentModel->find($componentId, $examId);
        if ($existing === null) {
            throw new InvalidArgumentException(sprintf('Component %d not found for exam %d.', $componentId, $examId));
        }

        $code = trim((string) $params['code']);
        $rawField = (string) ($params['raw_field'] ?? '');

        if ($this->ci->ReportCardExamComponentModel->codeExists($examId, $code, $componentId)) {
            throw new InvalidArgumentException(sprintf('Component code "%s" already exists for this exam.', $code));
        }

        if ($this->ci->ReportCardExamComponentModel->rawFieldExists($examId, $rawField, $componentId)) {
            throw new InvalidArgumentException(sprintf(
                'This exam already has a component using the "%s" mark slot. Each slot can only be used once per exam.',
                $rawField
            ));
        }

        $this->ci->ReportCardExamComponentModel->update($componentId, $examId, [
            'name' => trim((string) $params['name']),
            'code' => $code,
            'raw_field' => $rawField,
            'full_marks' => (float) $params['full_marks'],
            'weightage' => (float) $params['weightage'],
            'pass_marks' => isset($params['pass_marks']) && $params['pass_marks'] !== '' ? (float) $params['pass_marks'] : null,
            'sort_order' => isset($params['sort_order']) ? (int) $params['sort_order'] : (int) $existing['sort_order'],
            'status' => $params['status'] ?? $existing['status']
        ]);

        return $this->ci->ReportCardExamComponentModel->find($componentId, $examId);
    }

    public function delete(int $componentId, int $examId, int $branchId): void
    {
        $exam = $this->ci->reportcardexamservice->requireExam($examId, $branchId);
        $this->ci->reportcardexamservice->ensureEditable($exam);

        $existing = $this->ci->ReportCardExamComponentModel->find($componentId, $examId);
        if ($existing === null) {
            throw new InvalidArgumentException(sprintf('Component %d not found for exam %d.', $componentId, $examId));
        }

        // FK ON DELETE CASCADE removes any subject-component rows using it.
        $this->ci->ReportCardExamComponentModel->delete($componentId, $examId);

        $this->ci->reportcardexamservice->recomputeConfiguredStatus($examId, $branchId);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function list(int $examId, int $branchId): array
    {
        $this->ci->reportcardexamservice->requireExam($examId, $branchId);

        return $this->ci->ReportCardExamComponentModel->listForExam($examId);
    }
}
