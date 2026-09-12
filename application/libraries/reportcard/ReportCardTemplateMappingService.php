<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Template selection + column mapping for a report-card exam's class.
 * Reads the assigned template through the existing, unmodified
 * ReportCardTemplateResolver (read-only - this module never edits
 * marksheet_template/assign_templete/temp_json) and writes mappings
 * into the existing report_card_column_sources table via
 * ReportCardColumnSourceModel, connecting each "marks"-type template
 * column to one of this exam's components.
 */
class ReportCardTemplateMappingService
{
    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('reportcard/ReportCardColumnSourceModel', 'ReportCardColumnSourceModel');
        $this->ci->load->model('reportcard/ReportCardExamComponentModel', 'ReportCardExamComponentModel');
        $this->ci->load->model('reportcard/ReportCardExamClassModel', 'ReportCardExamClassModel');
        $this->ci->load->library('reportcard/ReportCardExamService');
        $this->ci->load->library('reportcard/ReportCardColumnAutoMapper');
        $this->ci->load->library('ReportCardTemplateResolver');
    }

    /**
     * @return array<string,mixed>{template_id:int,template_name:string,components:array,tables:array}
     * @throws InvalidArgumentException when no valid template is resolvable for the class
     */
    public function templateColumns(int $examId, int $branchId, int $classId): array
    {
        $exam = $this->ci->reportcardexamservice->requireExam($examId, $branchId);
        $this->requireClassAttached($examId, $classId);

        $template = $this->ci->reportcardtemplateresolver->resolveForClass($classId);
        $this->ci->ReportCardExamClassModel->setResolvedTemplate($examId, $classId, $template['template_id']);

        $components = $this->ci->ReportCardExamComponentModel->listForExam($examId);
        $tableConfigs = $template['temp_json']['tableConfigs'] ?? [];
        $examType = (string) ($exam['exam_type'] ?? '');

        $componentIdsByRawField = [];
        foreach ($components as $component) {
            $componentIdsByRawField[$component['raw_field']] = (int) $component['id'];
        }

        $tables = [];
        foreach ($tableConfigs as $tableConfigKey => $tableConfig) {
            $columns = $tableConfig['columns'] ?? [];
            $markColumns = array_values(array_filter(
                $columns,
                static fn (array $column): bool => ($column['type'] ?? null) === 'marks'
            ));

            if ($markColumns === []) {
                continue;
            }

            $sources = $this->ci->ReportCardColumnSourceModel->listForTemplateTable(
                $template['template_id'],
                (string) $tableConfigKey
            );

            $sources += $this->ci->reportcardcolumnautomapper->autoMap(
                $template['template_id'],
                (string) $tableConfigKey,
                $markColumns,
                $sources,
                (int) $exam['fk_exam_id'],
                $examType,
                $components
            );

            $tables[] = [
                'table_config_key' => (string) $tableConfigKey,
                'columns' => array_map(static function (array $column) use ($sources, $componentIdsByRawField, $examType): array {
                    $columnId = (string) $column['id'];
                    $source = $sources[$columnId] ?? null;
                    $rawField = $source['raw_field'] ?? null;
                    $groupId = (string) ($column['groupId'] ?? '');

                    return [
                        'column_id' => $columnId,
                        'title' => $column['title'] ?? $columnId,
                        'full_marks' => $column['fullMarks'] ?? null,
                        'weightage' => $column['weightage'] ?? null,
                        'mapped' => $source !== null,
                        'raw_field' => $rawField,
                        'component_id' => $rawField !== null ? ($componentIdsByRawField[$rawField] ?? null) : null,
                        // Classification hint only, not enforced: this column's
                        // template group either has no group (common column) or
                        // matches this report-card exam's exam_type. A false
                        // value is not blocked from being mapped - it just means
                        // the column belongs to a differently-classified group
                        // (e.g. mapping a "half_yearly" column while configuring
                        // a "periodic_test" exam), which the caller may want to
                        // surface as a warning.
                        'group_id' => $groupId !== '' ? $groupId : null,
                        'matches_exam_type' => $groupId === '' || $groupId === $examType
                    ];
                }, $markColumns)
            ];
        }

        return [
            'template_id' => $template['template_id'],
            'template_name' => $template['name'],
            'exam_type' => $examType,
            'components' => $components,
            'tables' => $tables
        ];
    }

    /**
     * @param array<int,array{table_config_key:string,column_id:string,component_id:int}> $mappings
     * @return array<string,mixed>
     */
    public function saveTemplateMapping(int $examId, int $branchId, int $classId, array $mappings): array
    {
        $exam = $this->ci->reportcardexamservice->requireExam($examId, $branchId);
        $this->ci->reportcardexamservice->ensureEditable($exam);
        $this->requireClassAttached($examId, $classId);

        $template = $this->ci->reportcardtemplateresolver->resolveForClass($classId);
        $tableConfigs = $template['temp_json']['tableConfigs'] ?? [];

        $componentsById = [];
        foreach ($this->ci->ReportCardExamComponentModel->listForExam($examId) as $component) {
            $componentsById[(int) $component['id']] = $component;
        }

        $seen = [];
        foreach ($mappings as $mapping) {
            $tableConfigKey = (string) ($mapping['table_config_key'] ?? '');
            $columnId = (string) ($mapping['column_id'] ?? '');
            $componentId = (int) ($mapping['component_id'] ?? 0);

            $dedupeKey = $tableConfigKey . '::' . $columnId;
            if (isset($seen[$dedupeKey])) {
                throw new InvalidArgumentException(sprintf(
                    'Column "%s" in table "%s" was mapped more than once.',
                    $columnId,
                    $tableConfigKey
                ));
            }
            $seen[$dedupeKey] = true;

            if (!isset($tableConfigs[$tableConfigKey])) {
                throw new InvalidArgumentException(sprintf('Template has no table config "%s".', $tableConfigKey));
            }

            $columnExists = false;
            foreach ($tableConfigs[$tableConfigKey]['columns'] ?? [] as $column) {
                if (($column['id'] ?? null) === $columnId && ($column['type'] ?? null) === 'marks') {
                    $columnExists = true;
                    break;
                }
            }

            if (!$columnExists) {
                throw new InvalidArgumentException(sprintf(
                    'Table "%s" has no marks-type column "%s".',
                    $tableConfigKey,
                    $columnId
                ));
            }

            if (!isset($componentsById[$componentId])) {
                throw new InvalidArgumentException(sprintf('Component %d does not belong to exam %d.', $componentId, $examId));
            }

            $this->ci->ReportCardColumnSourceModel->upsert(
                $template['template_id'],
                $tableConfigKey,
                $columnId,
                (int) $exam['fk_exam_id'],
                $componentsById[$componentId]['raw_field']
            );
        }

        return $this->templateColumns($examId, $branchId, $classId);
    }

    private function requireClassAttached(int $examId, int $classId): void
    {
        if (!$this->ci->ReportCardExamClassModel->classAttached($examId, $classId)) {
            throw new InvalidArgumentException(sprintf('Class %d is not attached to exam %d.', $classId, $examId));
        }
    }
}
