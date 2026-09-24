<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Orchestrates report_card_exams lifecycle: create/update/delete,
 * class attach/detach, and the draft -> configured -> ready ->
 * published -> locked status machine (see database/report_card_exam_module.sql
 * and the module's plan doc for the full state description).
 *
 * "ready" is only ever stamped by ReportCardReadinessService as a side
 * effect of a readiness check - this class never sets it itself.
 * "configured" is recomputed here after every structural write
 * (components/classes/subjects) elsewhere in the module.
 */
class ReportCardExamService
{
    private const EDIT_LOCKED_STATUSES = ['published', 'locked'];

    /** @var CI_Controller */
    private $ci;

    /** @var CI_DB_query_builder|CI_DB_driver|CI_DB_mysqli_driver */
    private $db;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->database();
        $this->db = $this->ci->db;
        $this->ci->load->model('reportcard/ReportCardExamModel', 'ReportCardExamModel');
        $this->ci->load->model('reportcard/ReportCardExamClassModel', 'ReportCardExamClassModel');
        $this->ci->load->model('reportcard/ReportCardExamSubjectModel', 'ReportCardExamSubjectModel');
        $this->ci->load->model('reportcard/ReportCardExamComponentModel', 'ReportCardExamComponentModel');
        $this->ci->load->library('reportcard/LegacyExamRepository');
        $this->ci->load->library('reportcard/ReportCardExamValidationService');
        $this->ci->load->library('ReportCardTemplateResolver');
        $this->ci->load->model('reportcard/ReportCardExamGroupMappingModel', 'ReportCardExamGroupMappingModel');
    }

    /**
     * @param array<string,mixed> $filters optional: session_id, status
     * @return array{data:array<int,array<string,mixed>>,pagination:array<string,int>}
     */
    public function list(int $branchId, array $filters, int $page, int $limit): array
    {
        $page = max(1, $page);
        $limit = max(1, $limit);
        $total = $this->ci->ReportCardExamModel->countForBranch($branchId, $filters);
        $data = $this->ci->ReportCardExamModel->list($branchId, $filters, $limit, ($page - 1) * $limit);

        return [
            'data' => $data,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'total_pages' => (int) ceil($total / $limit)
            ]
        ];
    }

    /**
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    public function create(int $branchId, int $sessionId, string $createdBy, array $params): array
    {
        $name = trim((string) $params['exam_name']);
        $code = trim((string) $params['exam_code']);

        $this->ci->reportcardexamvalidationservice->ensureSessionBelongsToBranch($branchId, $sessionId);

        if ($this->ci->ReportCardExamModel->codeExists($branchId, $code)) {
            throw new InvalidArgumentException(sprintf('Exam code "%s" already exists for this branch.', $code));
        }

        if ($this->ci->ReportCardExamModel->nameExists($branchId, $sessionId, $name)) {
            throw new InvalidArgumentException(sprintf('An exam named "%s" already exists for this session.', $name));
        }

        $dateStart = $params['exam_date_start'] ?? null;
        $dateEnd = $params['exam_date_end'] ?? null;

        $this->db->trans_start();
        $this->db->trans_strict(false);

        $fkExamId = $this->ci->legacyexamrepository->createLinkedExam($branchId, $sessionId, $name, $dateStart, $dateEnd);

        $examId = $this->ci->ReportCardExamModel->create([
            'fk_branch_id' => $branchId,
            'session_id' => $sessionId,
            'fk_exam_id' => $fkExamId,
            'exam_name' => $name,
            'exam_code' => $code,
            'exam_type' => (string) $params['exam_type'],
            'exam_date_start' => $dateStart,
            'exam_date_end' => $dateEnd,
            'description' => $params['description'] ?? null,
            'status' => 'draft',
            'created_by' => $createdBy
        ]);

        $this->db->trans_complete();

        if ($this->db->trans_status() === false) {
            throw new RuntimeException('Unable to create report card exam.');
        }

        return $this->requireExam($examId, $branchId);
    }

    /**
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    public function update(int $examId, int $branchId, array $params): array
    {
        $exam = $this->requireExam($examId, $branchId);
        $this->ensureEditable($exam);

        $name = trim((string) $params['exam_name']);
        $code = trim((string) $params['exam_code']);
        $sessionId = (int) $params['session_id'];

        $this->ci->reportcardexamvalidationservice->ensureSessionBelongsToBranch($branchId, $sessionId);

        if ($this->ci->ReportCardExamModel->codeExists($branchId, $code, $examId)) {
            throw new InvalidArgumentException(sprintf('Exam code "%s" already exists for this branch.', $code));
        }

        if ($this->ci->ReportCardExamModel->nameExists($branchId, $sessionId, $name, $examId)) {
            throw new InvalidArgumentException(sprintf('An exam named "%s" already exists for this session.', $name));
        }

        $dateStart = $params['exam_date_start'] ?? null;
        $dateEnd = $params['exam_date_end'] ?? null;

        $this->db->trans_start();
        $this->db->trans_strict(false);

        if (!empty($exam['fk_exam_id'])) {
            $this->ci->legacyexamrepository->updateLinkedExam((int) $exam['fk_exam_id'], $name, $dateStart, $dateEnd);
        }

        $this->ci->ReportCardExamModel->update($examId, $branchId, [
            'session_id' => $sessionId,
            'exam_name' => $name,
            'exam_code' => $code,
            'exam_date_start' => $dateStart,
            'exam_date_end' => $dateEnd,
            'description' => $params['description'] ?? null
        ]);

        $this->db->trans_complete();

        if ($this->db->trans_status() === false) {
            throw new RuntimeException('Unable to update report card exam.');
        }

        return $this->requireExam($examId, $branchId);
    }

    public function delete(int $examId, int $branchId): void
    {
        $exam = $this->requireExam($examId, $branchId);

        if (in_array($exam['status'], self::EDIT_LOCKED_STATUSES, true)) {
            throw new InvalidArgumentException('A published or locked exam cannot be deleted.');
        }

        if ($this->ci->ReportCardExamGroupMappingModel->isUsedAsSource($examId)) {
            throw new InvalidArgumentException(sprintf(
                'Exam "%s" is used as a source exam in another exam\'s report card group mapping and cannot be deleted.',
                $exam['exam_name']
            ));
        }

        $this->db->trans_start();
        $this->db->trans_strict(false);

        if (!empty($exam['fk_exam_id'])) {
            $this->ci->legacyexamrepository->deleteLinkedExam((int) $exam['fk_exam_id']);
        }

        // FK ON DELETE CASCADE removes components/classes/subjects/subject-components.
        $this->ci->ReportCardExamModel->delete($examId, $branchId);

        $this->db->trans_complete();

        if ($this->db->trans_status() === false) {
            throw new RuntimeException('Unable to delete report card exam.');
        }
    }

    /**
     * @param array<int,int> $classIds
     * @return array<int,array<string,mixed>>
     */
    public function attachClasses(int $examId, int $branchId, array $classIds): array
    {
        $exam = $this->requireExam($examId, $branchId);
        $this->ensureEditable($exam);

        foreach ($classIds as $classId) {
            $this->ci->reportcardexamvalidationservice->ensureClassBelongsToBranch($branchId, (int) $classId);
        }

        $this->ci->ReportCardExamClassModel->attach($examId, array_map('intval', $classIds));

        foreach ($classIds as $classId) {
            $this->refreshResolvedTemplate($examId, (int) $classId);
        }

        $this->recomputeConfiguredStatus($examId, $branchId);

        return $this->ci->ReportCardExamClassModel->listForExam($examId);
    }

    public function detachClass(int $examId, int $branchId, int $classId): bool
    {
        $exam = $this->requireExam($examId, $branchId);
        $this->ensureEditable($exam);

        $removed = $this->ci->ReportCardExamClassModel->detach($examId, $classId);

        if ($removed) {
            $this->recomputeConfiguredStatus($examId, $branchId);
        }

        return $removed;
    }

    public function publish(int $examId, int $branchId): array
    {
        $exam = $this->requireExam($examId, $branchId);

        if ($exam['status'] !== 'ready') {
            throw new InvalidArgumentException('Only a ready exam can be published. Run the readiness check first.');
        }

        $this->ci->ReportCardExamModel->updateStatus($examId, $branchId, 'published');

        return $this->requireExam($examId, $branchId);
    }

    public function lock(int $examId, int $branchId): array
    {
        $exam = $this->requireExam($examId, $branchId);

        if (!in_array($exam['status'], ['ready', 'published'], true)) {
            throw new InvalidArgumentException('Only a ready or published exam can be locked.');
        }

        $this->ci->ReportCardExamModel->updateStatus($examId, $branchId, 'locked');

        return $this->requireExam($examId, $branchId);
    }

    public function markReady(int $examId, int $branchId): void
    {
        $exam = $this->requireExam($examId, $branchId);

        if (in_array($exam['status'], self::EDIT_LOCKED_STATUSES, true)) {
            return;
        }

        $this->ci->ReportCardExamModel->updateStatus($examId, $branchId, 'ready');
    }

    /**
     * Recomputes draft <-> configured based on current structural
     * completeness. Never called while the exam is published/locked
     * (writes that would trigger it are blocked by ensureEditable()
     * before reaching here), and demotes "ready" back to "configured"
     * or "draft" on any structural edit so a stale "ready" is never
     * shown after the configuration it was based on changed.
     */
    public function recomputeConfiguredStatus(int $examId, int $branchId): void
    {
        $exam = $this->ci->ReportCardExamModel->find($examId, $branchId);

        if ($exam === null || in_array($exam['status'], self::EDIT_LOCKED_STATUSES, true)) {
            return;
        }

        $isConfigured = $this->isStructurallyConfigured($examId);
        $newStatus = $isConfigured ? 'configured' : 'draft';

        if ($newStatus !== $exam['status']) {
            $this->ci->ReportCardExamModel->updateStatus($examId, $branchId, $newStatus);
        }
    }

    public function isStructurallyConfigured(int $examId): bool
    {
        if ($this->ci->ReportCardExamComponentModel->countForExam($examId) === 0) {
            return false;
        }

        $classIds = $this->ci->ReportCardExamClassModel->classIdsForExam($examId);

        if ($classIds === []) {
            return false;
        }

        foreach ($classIds as $classId) {
            if (!$this->ci->ReportCardExamSubjectModel->everyApplicableSubjectHasComponents($examId, $classId)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string,mixed>
     */
    public function requireExam(int $examId, int $branchId): array
    {
        $exam = $this->ci->ReportCardExamModel->find($examId, $branchId);

        if ($exam === null) {
            throw new InvalidArgumentException(sprintf('Report card exam %d not found.', $examId));
        }

        return $exam;
    }

    /**
     * requireExam()'s row plus the exam's attached class_ids
     * (report_card_exam_classes - an exam can cover more than one
     * class, hence an array rather than a single class_id) and
     * class_data - the same ids resolved to {label, value} pairs via
     * the classes table, in class_ids order. A class_id that no longer
     * resolves (deleted class) is silently omitted from class_data
     * rather than failing the whole response.
     *
     * @return array<string,mixed>
     */
    public function detail(int $examId, int $branchId): array
    {
        $exam = $this->requireExam($examId, $branchId);

        $classIds = $this->ci->ReportCardExamClassModel->classIdsForExam($examId);
        $exam['class_ids'] = $classIds;

        $classNamesById = [];
        foreach ($this->ci->legacyexamrepository->classesByIds($branchId, $classIds) as $class) {
            $classNamesById[$class['id']] = $class['class'];
        }

        $classData = [];
        foreach ($classIds as $classId) {
            if (isset($classNamesById[$classId])) {
                $classData[] = ['label' => $classNamesById[$classId], 'value' => $classId];
            }
        }
        $exam['class_data'] = $classData;

        return $exam;
    }

    /**
     * @param array<string,mixed> $exam
     */
    public function ensureEditable(array $exam): void
    {
        if (in_array($exam['status'], self::EDIT_LOCKED_STATUSES, true)) {
            throw new InvalidArgumentException(sprintf(
                'Exam "%s" is %s and can no longer be modified.',
                $exam['exam_name'],
                $exam['status']
            ));
        }
    }

    private function refreshResolvedTemplate(int $examId, int $classId): void
    {
        try {
            $template = $this->ci->reportcardtemplateresolver->resolveForClass($classId);
            $this->ci->ReportCardExamClassModel->setResolvedTemplate($examId, $classId, $template['template_id']);
        } catch (InvalidArgumentException $exception) {
            $this->ci->ReportCardExamClassModel->setResolvedTemplate($examId, $classId, null);
        }
    }
}
