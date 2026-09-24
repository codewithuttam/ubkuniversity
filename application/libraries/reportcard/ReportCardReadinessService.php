<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * The pre-generation readiness check the frozen Report Card Generation
 * engine has never had: today a missing template, an unmapped column,
 * or a student with no marks entered only surfaces as a per-student
 * failure/blank-zero deep inside generation. This walks every attached
 * class and reports every problem up front, read-only, reusing the
 * existing ReportCardTemplateResolver and ReportCardColumnSourceResolver
 * exactly as the generation engine itself uses them.
 */
class ReportCardReadinessService
{
    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->library('reportcard/ReportCardExamService');
        $this->ci->load->library('reportcard/LegacyExamRepository');
        $this->ci->load->library('ReportCardTemplateResolver');
        $this->ci->load->library('ReportCardColumnSourceResolver');
        $this->ci->load->library('ReportCardGroupFilter');
        $this->ci->load->library('ReportCardGroupSourceResolver');
        $this->ci->load->library('reportcard/ReportCardColumnAutoMapper');
        $this->ci->load->model('reportcard/ReportCardExamClassModel', 'ReportCardExamClassModel');
        $this->ci->load->model('reportcard/ReportCardExamSubjectModel', 'ReportCardExamSubjectModel');
        $this->ci->load->model('reportcard/ReportCardExamComponentModel', 'ReportCardExamComponentModel');
        $this->ci->load->model('reportcard/ReportCardColumnSourceModel', 'ReportCardColumnSourceModel');
    }

    /**
     * @return array{exam_id:int,status:string,checks:array<string,bool>,issues:array<int,array{type:string,message:string}>}
     */
    public function check(int $examId, int $branchId): array
    {
        $exam = $this->ci->reportcardexamservice->requireExam($examId, $branchId);
        $issues = [];

        $examOk = !empty($exam['fk_exam_id']);
        if (!$examOk) {
            $issues[] = ['type' => 'exam', 'message' => 'Exam has no linked exam record.'];
        }

        $componentsOk = $this->ci->ReportCardExamComponentModel->countForExam($examId) > 0;
        if (!$componentsOk) {
            $issues[] = ['type' => 'components', 'message' => 'No exam components configured.'];
        }

        $componentByRawField = [];
        foreach ($this->ci->ReportCardExamComponentModel->listForExam($examId) as $component) {
            if (($component['status'] ?? 'active') === 'active') {
                $componentByRawField[$component['raw_field']] = $component;
            }
        }

        $classIds = $this->ci->ReportCardExamClassModel->classIdsForExam($examId);
        if ($classIds === []) {
            $issues[] = ['type' => 'classes', 'message' => 'No classes attached to this exam.'];
        }

        // Mirrors ReportCardDataService::buildTable()'s column selection:
        // a group with mapping rows renders via synthetic source-exam
        // columns (ReportCardGroupSourceResolver), never via a static
        // report_card_column_sources row, and a group with neither mapping
        // rows nor a matching exam_type is never rendered at all. Checking
        // every declared column regardless of group (as templateColumns()
        // does for the mapping UI) would demand mappings generation itself
        // never looks up, permanently blocking "ready" for a template
        // whose tableConfig carries other exam_types' columns too.
        $examType = (string) ($exam['exam_type'] ?? '');
        $mappedGroupIds = $this->ci->reportcardgroupsourceresolver->mappedGroupIds($examId);

        $classesOk = $classIds !== [];
        $studentsOk = $classIds !== [];
        $templatesOk = $classIds !== [];
        $templateJsonOk = $classIds !== [];
        $columnMappingsOk = $classIds !== [];
        $subjectsOk = $classIds !== [];
        $marksOk = true;

        foreach ($classIds as $classId) {
            $className = $this->className($branchId, $classId);

            $studentIds = $this->ci->legacyexamrepository->activeStudentIds($branchId, $classId, (int) $exam['session_id']);
            if ($studentIds === []) {
                $studentsOk = false;
                $issues[] = [
                    'type' => 'students',
                    'message' => sprintf('Class "%s" (ID %d) has no active students.', $className, $classId)
                ];
            }

            try {
                $template = $this->ci->reportcardtemplateresolver->resolveForClass($classId);
            } catch (InvalidArgumentException $exception) {
                $templatesOk = false;
                $templateJsonOk = false;
                $columnMappingsOk = false;
                $subjectsOk = false;
                $issues[] = ['type' => 'template', 'message' => $exception->getMessage()];
                continue;
            }

            $tableConfigs = $template['temp_json']['tableConfigs'] ?? [];
            if ($tableConfigs === []) {
                $templateJsonOk = false;
                $issues[] = [
                    'type' => 'template_json',
                    'message' => sprintf('Template "%s" has no tableConfigs.', $template['name'])
                ];
            }

            // Actual-subjects readiness (class_subjects, via
            // ReportCardExamSubjectModel) is intentionally independent of
            // the assigned template's declared subject names: the same
            // template is reused across classes and may carry demo/static
            // subject names (e.g. "Mathematics") that do not match a given
            // class's real subjects (e.g. "NUMERACY") - that mismatch is
            // not a readiness failure. See ReportCardMarksEntryService for
            // where actual class subjects are the sole source of truth.
            $applicableSubjectIds = $this->ci->ReportCardExamSubjectModel->applicableSubjectIds($examId, $classId);
            if ($applicableSubjectIds === []) {
                $subjectsOk = false;
                $issues[] = [
                    'type' => 'subjects',
                    'message' => sprintf('No applicable subjects configured for class "%s" (ID %d).', $className, $classId)
                ];
            }

            $this->checkMarksExist(
                [
                    'exam_id' => $examId,
                    'exam_legacy_id' => (int) $exam['fk_exam_id'],
                    'class_id' => $classId,
                    'class_name' => $className
                ],
                $this->subjectsWithNames($branchId, $classId, $applicableSubjectIds),
                $studentIds,
                $componentByRawField,
                $marksOk,
                $issues
            );

            foreach ($tableConfigs as $tableConfigKey => $tableConfig) {
                $allColumns = $tableConfig['columns'] ?? [];
                $columns = $mappedGroupIds === []
                    ? $this->ci->reportcardgroupfilter->filterColumnsByExamType($allColumns, $examType)
                    : array_values(array_filter($allColumns, static function (array $column) use ($mappedGroupIds): bool {
                        $groupId = (string) ($column['groupId'] ?? '');

                        return $groupId === '' || in_array($groupId, $mappedGroupIds, true);
                    }));

                $markColumns = array_values(array_filter($columns, static function (array $column) use ($mappedGroupIds): bool {
                    if (($column['type'] ?? null) !== 'marks') {
                        return false;
                    }

                    $groupId = (string) ($column['groupId'] ?? '');

                    // A group with mapping rows renders via
                    // ReportCardGroupSourceResolver's synthetic columns, not
                    // a static report_card_column_sources row - only a
                    // group-agnostic marks column still needs one once any
                    // group mapping exists for this exam.
                    return $mappedGroupIds === [] || $groupId === '';
                }));
                $markColumnIds = array_values(array_map(
                    static fn (array $column): string => (string) $column['id'],
                    $markColumns
                ));

                if ($markColumnIds === []) {
                    continue;
                }

                $this->ci->reportcardcolumnautomapper->autoMap(
                    $template['template_id'],
                    (string) $tableConfigKey,
                    $markColumns,
                    $this->ci->ReportCardColumnSourceModel->listForTemplateTable($template['template_id'], (string) $tableConfigKey),
                    (int) $exam['fk_exam_id'],
                    $examType,
                    array_values($componentByRawField)
                );

                try {
                    $sources = $this->ci->reportcardcolumnsourceresolver->resolveSources(
                        $template['template_id'],
                        (string) $tableConfigKey,
                        $markColumnIds
                    );
                } catch (InvalidArgumentException $exception) {
                    $columnMappingsOk = false;
                    $issues[] = ['type' => 'column_mappings', 'message' => $exception->getMessage()];
                    continue;
                }

                $this->checkColumnComponentsResolved(
                    $sources,
                    (int) $exam['fk_exam_id'],
                    $componentByRawField,
                    (string) $tableConfigKey,
                    $componentsOk,
                    $issues
                );
            }
        }

        $checks = [
            'exam' => $examOk,
            'classes' => $classesOk,
            'students' => $studentsOk,
            'templates' => $templatesOk,
            'template_json' => $templateJsonOk,
            'column_mappings' => $columnMappingsOk,
            'subjects' => $subjectsOk,
            'components' => $componentsOk,
            'marks' => $marksOk
        ];

        $ready = $issues === [] && !in_array(false, $checks, true);

        if ($ready) {
            $this->ci->reportcardexamservice->markReady($examId, $branchId);
        }

        return [
            'exam_id' => $examId,
            'status' => $ready ? 'ready' : 'not_ready',
            'checks' => $checks,
            'issues' => $issues
        ];
    }

    /**
     * Confirms each mapped column's raw_field still resolves to a real,
     * active component belonging to *this* exam - the same
     * report_card_exam_components/raw_field relationship
     * ReportCardTemplateMappingService::saveTemplateMapping() writes and
     * templateColumns() reads back as component_id. report_card_column_sources
     * is keyed by (template, table, column) only, not by exam, so a row
     * can point at a raw_field/fk_exam_id left behind by a different
     * report-card exam that previously mapped the same template/column;
     * that must fail this check rather than be silently treated as valid.
     *
     * @param array<string,array{fk_exam_id:int,raw_field:string}> $sources column_id => source
     * @param array<string,array<string,mixed>> $componentByRawField this exam's active components, keyed by raw_field
     * @param array<int,array{type:string,message:string}> $issues
     */
    private function checkColumnComponentsResolved(
        array $sources,
        int $examLegacyId,
        array $componentByRawField,
        string $tableConfigKey,
        bool &$componentsOk,
        array &$issues
    ): void {
        foreach ($sources as $columnId => $source) {
            $rawField = $source['raw_field'];

            if ($source['fk_exam_id'] !== $examLegacyId || !isset($componentByRawField[$rawField])) {
                $componentsOk = false;
                $issues[] = [
                    'type' => 'components',
                    'message' => sprintf(
                        'Column "%s" in table "%s" is mapped to raw_field "%s", which has no active component belonging to this exam.',
                        $columnId,
                        $tableConfigKey,
                        $rawField
                    )
                ];
            }
        }
    }

    /**
     * Marks completeness driven purely by actual class subjects + each
     * subject's own configured components (report_card_exam_subject_components)
     * + active students - never by the template's column mappings, so a
     * template reused across classes cannot make one class's marks look
     * "complete" or "incomplete" because of another class's column setup.
     * Only components that are both configured for the subject AND active
     * on the exam are counted, matching what "components" readiness
     * already requires to be true.
     *
     * @param array{exam_id:int,exam_legacy_id:int,class_id:int,class_name:string} $examContext
     * @param array<int,array{id:int,name:string}> $subjects applicable subjects for this class, with names
     * @param array<int,int> $studentIds
     * @param array<string,array<string,mixed>> $componentByRawField this exam's active components, keyed by raw_field
     * @param array<int,array{type:string,message:string}> $issues
     */
    private function checkMarksExist(
        array $examContext,
        array $subjects,
        array $studentIds,
        array $componentByRawField,
        bool &$marksOk,
        array &$issues
    ): void {
        $examId = $examContext['exam_id'];
        $examLegacyId = $examContext['exam_legacy_id'];
        $classId = $examContext['class_id'];
        $className = $examContext['class_name'];

        if ($subjects === [] || $studentIds === [] || $examLegacyId === 0) {
            return;
        }

        foreach ($subjects as $subject) {
            $subjectId = $subject['id'];
            $subjectName = $subject['name'];

            $subjectComponents = array_values(array_filter(
                $this->ci->ReportCardExamSubjectModel->subjectComponents($examId, $classId, $subjectId),
                static fn (array $component): bool => isset($componentByRawField[$component['raw_field'] ?? ''])
            ));

            if ($subjectComponents === []) {
                $marksOk = false;
                $issues[] = [
                    'type' => 'marks',
                    'class_id' => $classId,
                    'subject_id' => $subjectId,
                    'missing_students' => count($studentIds),
                    'missing_components' => [],
                    'message' => sprintf(
                        'No active components configured for subject "%s" (ID %d) in class "%s" (ID %d).',
                        $subjectName,
                        $subjectId,
                        $className,
                        $classId
                    )
                ];
                continue;
            }

            $missingStudentIds = [];
            $missingComponentNames = [];

            foreach ($subjectComponents as $component) {
                $rawField = (string) ($component['raw_field'] ?? '');
                if ($rawField === '') {
                    continue;
                }

                $missingForComponent = 0;
                foreach ($studentIds as $studentId) {
                    if (!$this->ci->legacyexamrepository->hasMarks($examLegacyId, $studentId, $subjectId, $rawField)) {
                        $missingForComponent++;
                        $missingStudentIds[$studentId] = true;
                    }
                }

                if ($missingForComponent > 0) {
                    $missingComponentNames[] = (string) ($component['component_name'] ?? $rawField);
                }
            }

            if ($missingComponentNames !== []) {
                $marksOk = false;
                $issues[] = [
                    'type' => 'marks',
                    'class_id' => $classId,
                    'subject_id' => $subjectId,
                    'missing_students' => count($missingStudentIds),
                    'missing_components' => $missingComponentNames,
                    'message' => sprintf(
                        '%s marks are missing for %d of %d student(s) in class "%s" (ID %d), subject "%s" (ID %d).',
                        implode(', ', $missingComponentNames),
                        count($missingStudentIds),
                        count($studentIds),
                        $className,
                        $classId,
                        $subjectName,
                        $subjectId
                    )
                ];
            }
        }
    }

    private function className(int $branchId, int $classId): string
    {
        $classes = $this->ci->legacyexamrepository->classesByIds($branchId, [$classId]);

        return $classes[0]['class'] ?? 'Unknown';
    }

    /**
     * @param array<int,int> $subjectIds
     * @return array<int,array{id:int,name:string}>
     */
    private function subjectsWithNames(int $branchId, int $classId, array $subjectIds): array
    {
        $namesById = [];
        foreach ($this->ci->legacyexamrepository->classSubjects($branchId, $classId) as $subject) {
            $namesById[$subject['id']] = $subject['name'];
        }

        return array_map(
            static fn (int $subjectId): array => ['id' => $subjectId, 'name' => $namesById[$subjectId] ?? 'Unknown'],
            $subjectIds
        );
    }
}
