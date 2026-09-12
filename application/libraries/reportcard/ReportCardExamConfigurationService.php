<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Subject-wise configuration orchestration: which class_subjects apply
 * to an exam's class, and which components (with what full marks /
 * weightage) apply to each applicable subject. Saving applicable
 * subjects also syncs exam_schedules rows via LegacyExamRepository, so
 * the frozen ReportCardDataService::resolveClassSubjects() finds them.
 *
 * Per-subject full_marks/weightage stored here are planning/validation
 * data - see report_card_exam_subject_components' schema comment for
 * why the frozen calculation engine cannot actually apply them.
 */
class ReportCardExamConfigurationService
{
    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('reportcard/ReportCardExamSubjectModel', 'ReportCardExamSubjectModel');
        $this->ci->load->model('reportcard/ReportCardExamClassModel', 'ReportCardExamClassModel');
        $this->ci->load->model('reportcard/ReportCardExamComponentModel', 'ReportCardExamComponentModel');
        $this->ci->load->library('reportcard/LegacyExamRepository');
        $this->ci->load->library('reportcard/ReportCardExamValidationService');
        $this->ci->load->library('reportcard/ReportCardExamService');
    }

    /**
     * @return array<int,array<string,mixed>> every class_subjects subject for this class, each
     *         carrying whatever applicability/component config has been saved so far
     */
    public function listSubjects(int $examId, int $branchId, int $classId): array
    {
        $exam = $this->ci->reportcardexamservice->requireExam($examId, $branchId);
        $this->requireClassAttached($examId, $classId);

        $classSubjects = $this->ci->legacyexamrepository->classSubjects($branchId, $classId);
        $saved = $this->ci->ReportCardExamSubjectModel->listSubjects($examId, $classId);
        $savedBySubject = [];
        foreach ($saved as $row) {
            $savedBySubject[(int) $row['subject_id']] = $row;
        }

        $result = [];
        foreach ($classSubjects as $subject) {
            $subjectId = $subject['id'];
            $savedRow = $savedBySubject[$subjectId] ?? null;

            $result[] = [
                'subject_id' => $subjectId,
                'subject_name' => $subject['name'],
                'is_applicable' => $savedRow !== null ? (bool) $savedRow['is_applicable'] : false,
                'components' => $this->ci->ReportCardExamSubjectModel->subjectComponents($examId, $classId, $subjectId)
            ];
        }

        return $result;
    }

    /**
     * @param array<int,array{subject_id:int,is_applicable:bool}> $subjects
     * @return array<int,array<string,mixed>>
     */
    public function saveSubjects(int $examId, int $branchId, int $classId, array $subjects): array
    {
        $exam = $this->ci->reportcardexamservice->requireExam($examId, $branchId);
        $this->ci->reportcardexamservice->ensureEditable($exam);
        $this->requireClassAttached($examId, $classId);

        $classSubjects = $this->ci->legacyexamrepository->classSubjects($branchId, $classId);
        $validSubjectIds = array_flip(array_map(static fn (array $s): int => $s['id'], $classSubjects));

        $seen = [];
        foreach ($subjects as $subject) {
            $subjectId = (int) ($subject['subject_id'] ?? 0);

            if (!isset($validSubjectIds[$subjectId])) {
                throw new InvalidArgumentException(sprintf('Subject %d is not assigned to class %d.', $subjectId, $classId));
            }

            if (isset($seen[$subjectId])) {
                throw new InvalidArgumentException(sprintf('Subject %d was supplied more than once.', $subjectId));
            }
            $seen[$subjectId] = true;
        }

        $this->ci->ReportCardExamSubjectModel->saveSubjects($examId, $classId, $subjects);

        $applicableIds = $this->ci->ReportCardExamSubjectModel->applicableSubjectIds($examId, $classId);
        [$defaultFullMarks, $defaultPassingMarks] = $this->defaultScheduleMarks($examId);

        $this->ci->legacyexamrepository->syncClassSubjectSchedules(
            (int) $exam['fk_exam_id'],
            (int) $exam['session_id'],
            $classId,
            $applicableIds,
            $defaultFullMarks,
            $defaultPassingMarks,
            $exam['exam_date_start']
        );

        $this->ci->reportcardexamservice->recomputeConfiguredStatus($examId, $branchId);

        return $this->listSubjects($examId, $branchId, $classId);
    }

    /**
     * @param array<int,array{component_id:int,full_marks:float,weightage:float,pass_marks:?float}> $components
     * @return array<int,array<string,mixed>>
     */
    public function saveSubjectComponents(int $examId, int $branchId, int $classId, int $subjectId, array $components): array
    {
        $exam = $this->ci->reportcardexamservice->requireExam($examId, $branchId);
        $this->ci->reportcardexamservice->ensureEditable($exam);
        $this->requireClassAttached($examId, $classId);
        $this->requireSubjectApplicable($examId, $branchId, $classId, $subjectId);

        $seen = [];
        foreach ($components as $component) {
            $errors = $this->ci->reportcardexamvalidationservice->validateSubjectComponentPayload($component);
            if ($errors !== []) {
                throw new InvalidArgumentException($errors[0]['message']);
            }

            $componentId = (int) $component['component_id'];

            if (isset($seen[$componentId])) {
                throw new InvalidArgumentException(sprintf('Component %d was supplied more than once.', $componentId));
            }
            $seen[$componentId] = true;

            if ($this->ci->ReportCardExamComponentModel->find($componentId, $examId) === null) {
                throw new InvalidArgumentException(sprintf('Component %d does not belong to exam %d.', $componentId, $examId));
            }
        }

        $this->ci->ReportCardExamSubjectModel->replaceSubjectComponents($examId, $classId, $subjectId, $components);
        $this->ci->reportcardexamservice->recomputeConfiguredStatus($examId, $branchId);

        return $this->ci->ReportCardExamSubjectModel->subjectComponents($examId, $classId, $subjectId);
    }

    private function requireClassAttached(int $examId, int $classId): void
    {
        if (!$this->ci->ReportCardExamClassModel->classAttached($examId, $classId)) {
            throw new InvalidArgumentException(sprintf('Class %d is not attached to exam %d.', $classId, $examId));
        }
    }

    private function requireSubjectApplicable(int $examId, int $branchId, int $classId, int $subjectId): void
    {
        $applicable = $this->ci->ReportCardExamSubjectModel->applicableSubjectIds($examId, $classId);

        if (!in_array($subjectId, $applicable, true)) {
            throw new InvalidArgumentException(sprintf(
                'Subject "%s" (ID %d) is not marked applicable for class "%s" (ID %d) on this exam.',
                $this->subjectName($branchId, $classId, $subjectId),
                $subjectId,
                $this->className($branchId, $classId),
                $classId
            ));
        }
    }

    private function subjectName(int $branchId, int $classId, int $subjectId): string
    {
        foreach ($this->ci->legacyexamrepository->classSubjects($branchId, $classId) as $subject) {
            if ($subject['id'] === $subjectId) {
                return $subject['name'];
            }
        }

        return 'Unknown';
    }

    private function className(int $branchId, int $classId): string
    {
        $classes = $this->ci->legacyexamrepository->classesByIds($branchId, [$classId]);

        return $classes[0]['class'] ?? 'Unknown';
    }

    /**
     * Cosmetic defaults for the compatibility exam_schedules row - see
     * LegacyExamRepository::syncClassSubjectSchedules(). Uses the
     * exam_marks-slot component's full/pass marks when one is
     * configured, since that is the closest legacy analogue to
     * exam_schedules.full_marks/passing_marks.
     *
     * @return array{0:float,1:float}
     */
    private function defaultScheduleMarks(int $examId): array
    {
        foreach ($this->ci->ReportCardExamComponentModel->listForExam($examId) as $component) {
            if ($component['raw_field'] === 'exam_marks') {
                return [(float) $component['full_marks'], (float) ($component['pass_marks'] ?? 0)];
            }
        }

        return [0.0, 0.0];
    }
}
