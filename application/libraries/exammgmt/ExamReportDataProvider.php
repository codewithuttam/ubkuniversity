<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/ExamCalculationEngine.php';

/**
 * Builds, for one report exam node and a set of students, the same
 * "reportData" object ReportCardRenderer already consumes - so the
 * dynamic template JSON, the renderer, PDF generation and the worker are
 * all unchanged; only where the numbers come from differs.
 *
 * TEMPLATE BINDING (the part that removes per-column source mapping)
 * ------------------------------------------------------------------
 * A template's tableConfigs entry opts in with "source": "exammgmt" and
 * describes columns by what they mean, not by a storage slot:
 *
 *   {"type":"subject"}                                  row label
 *   {"type":"node","nodeCode":"UT1","field":"obtained"}  one exam's result
 *   {"type":"node","field":"grade"}                      the report exam itself
 *   {"type":"component","nodeCode":"HY","component":"Theory"}
 *   {"type":"components","nodeCode":"HY"}                one column per component
 *                                                        (grouped under the exam's name)
 *   {"type":"children","expandComponents":true}          one column (or component
 *                                                        group) per child of the report exam
 *
 * field = obtained (default) | max | percentage | grade | pass.
 * Columns are expanded from the live exam structure at generation time,
 * so adding a component or an exam to the tree needs no template edit.
 */
class ExamReportDataProvider
{
    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->library('reportcard/LegacyExamRepository');
        $this->ci->load->library('ReportCardDataService');
        $this->ci->load->library('exammgmt/ExamTreeLoader');
        $this->ci->load->model('exammgmt/ExamMgmtExamModel', 'ExamMgmtExamModel');
        $this->ci->load->model('exammgmt/ExamMgmtGradingModel', 'ExamMgmtGradingModel');
        $this->ci->load->model('exammgmt/ExamMgmtCoScholasticModel', 'ExamMgmtCoScholasticModel');
    }

    /**
     * @param array<int,int> $studentIds
     * @param array{template_id:int,name:string,temp_json:array<string,mixed>} $template
     * @return array<int,array<string,mixed>> studentId => reportData
     * @throws InvalidArgumentException
     */
    public function build(int $examId, int $branchId, array $studentIds, array $template): array
    {
        $exam = $this->ci->ExamMgmtExamModel->find($examId, $branchId);
        if ($exam === null) {
            throw new InvalidArgumentException(sprintf('Exam %d not found.', $examId));
        }
        if ($studentIds === []) {
            return [];
        }

        // Rank is a class-wide position, so it is computed over every active
        // student of the class even when only one report is being built -
        // otherwise a single-student PDF would always rank itself 1.
        $classIds = array_map(
            static fn (array $student): int => (int) $student['id'],
            $this->ci->legacyexamrepository->classSectionRoster($branchId, (int) $exam['class_id'], 0, (int) $exam['session_id'])
        );
        $rankPool = array_values(array_unique(array_merge($studentIds, $classIds)));

        $loaded = $this->ci->examtreeloader->load($examId, $rankPool);
        $engine = new ExamCalculationEngine($loaded['tree'], $loaded['marks'], $loaded['bands']);
        $subjects = $engine->subjects($examId);

        if ($subjects === []) {
            throw new InvalidArgumentException(sprintf('Exam "%s" has no subjects configured.', $exam['name']));
        }

        $codeToNode = [];
        foreach ($loaded['tree'] as $nodeId => $node) {
            $codeToNode[$node['code']] = $nodeId;
        }

        $subjectNames = [];
        foreach ($this->ci->legacyexamrepository->classSubjects($branchId, (int) $exam['class_id']) as $subject) {
            $subjectNames[$subject['id']] = $subject['name'];
        }

        $tableConfigs = (array) ($template['temp_json']['tableConfigs'] ?? []);
        $tablePlans = [];
        foreach ($tableConfigs as $key => $config) {
            if (($config['source'] ?? '') === 'exammgmt') {
                $tablePlans[(string) $key] = $this->planTable((array) $config, $loaded['tree'], $codeToNode, $examId, $engine);
            }
        }

        $school = $this->ci->reportcarddataservice->resolveSchool($branchId, (int) $exam['session_id']);
        $ranks = $engine->ranks($examId, $rankPool);
        $gradingScale = $this->gradingLegend($loaded['tree'][$examId]['fk_grading_scale_id'] ?? null, $loaded['bands']);
        $coScholastic = $this->coScholasticRows($exam, $branchId, $studentIds);
        $remarks = $this->ci->ExamMgmtCoScholasticModel->remarksForExam($examId, $studentIds);

        $result = [];
        foreach ($studentIds as $studentId) {
            $overall = $engine->overall($examId, $studentId);

            $tables = [];
            foreach ($tablePlans as $key => $plan) {
                $tables[$key] = $this->fillTable($plan, $engine, $subjects, $subjectNames, $studentId);
            }

            $result[$studentId] = [
                'student' => $this->ci->reportcarddataservice->resolveStudent($studentId),
                'school' => $school,
                'exam' => ['name' => (string) $exam['name'], 'code' => (string) $exam['code'], 'examType' => (string) $exam['code']],
                'tables' => $tables,
                'coScholastic' => $coScholastic[$studentId] ?? [],
                'gradingScale' => $gradingScale,
                'remarks' => $remarks[$studentId] ?? '',
                'overall' => [
                    'obtained' => $overall['obtained'],
                    'fullMarks' => $overall['max'],
                    'percentage' => $overall['percentage'],
                    'grade' => $overall['grade'],
                    'result' => (string) ($overall['result'] ?? ''),
                    'rank' => $ranks[$studentId] ?? ''
                ]
            ];
        }

        return $result;
    }

    /**
     * Expands a template table's column specs against the live tree, once
     * per report (not per student).
     *
     * @param array<string,mixed> $config
     * @param array<int,array<string,mixed>> $tree
     * @param array<string,int> $codeToNode
     * @return array{columns:array<int,array<string,mixed>>,groups:array<int,array{id:string,title:string}>}
     */
    private function planTable(array $config, array $tree, array $codeToNode, int $rootId, ExamCalculationEngine $engine): array
    {
        $columns = [];
        $groups = [];

        foreach ((array) ($config['groups'] ?? []) as $group) {
            $groups[(string) $group['id']] = ['id' => (string) $group['id'], 'title' => (string) ($group['title'] ?? '')];
        }

        foreach ((array) ($config['columns'] ?? []) as $spec) {
            $type = (string) ($spec['type'] ?? '');
            $visible = ($spec['visible'] ?? true) !== false;

            switch ($type) {
                case 'subject':
                    $columns[] = ['id' => (string) ($spec['id'] ?? 'subject'), 'title' => (string) ($spec['title'] ?? 'Subject'), 'type' => 'subject', 'groupId' => '', 'visible' => $visible];
                    break;

                case 'node':
                    $nodeId = $this->nodeFor($spec, $codeToNode, $rootId);
                    $field = (string) ($spec['field'] ?? 'obtained');
                    $columns[] = [
                        'id' => (string) ($spec['id'] ?? 'n' . $nodeId . '_' . $field),
                        'title' => (string) ($spec['title'] ?? $tree[$nodeId]['name']),
                        'type' => 'value',
                        'groupId' => (string) ($spec['groupId'] ?? ''),
                        'visible' => $visible,
                        'source' => ['kind' => 'node', 'node_id' => $nodeId, 'field' => $field]
                    ];
                    break;

                case 'component':
                    $nodeId = $this->nodeFor($spec, $codeToNode, $rootId);
                    $componentName = (string) ($spec['component'] ?? '');
                    $columns[] = [
                        'id' => (string) ($spec['id'] ?? 'n' . $nodeId . '_c_' . $this->slug($componentName)),
                        'title' => (string) ($spec['title'] ?? $componentName),
                        'type' => 'value',
                        'groupId' => (string) ($spec['groupId'] ?? ''),
                        'visible' => $visible,
                        'source' => ['kind' => 'component', 'node_id' => $nodeId, 'component' => $componentName, 'field' => (string) ($spec['field'] ?? 'obtained')]
                    ];
                    break;

                case 'components':
                    $nodeId = $this->nodeFor($spec, $codeToNode, $rootId);
                    $groupId = 'n' . $nodeId;
                    $groups[$groupId] = ['id' => $groupId, 'title' => (string) ($spec['groupTitle'] ?? $tree[$nodeId]['name'])];
                    foreach ($this->componentNames($tree[$nodeId]) as $name) {
                        $columns[] = [
                            'id' => 'n' . $nodeId . '_c_' . $this->slug($name),
                            'title' => $name,
                            'type' => 'value',
                            'groupId' => $groupId,
                            'visible' => $visible,
                            'source' => ['kind' => 'component', 'node_id' => $nodeId, 'component' => $name, 'field' => 'obtained']
                        ];
                    }
                    if (!empty($spec['includeTotal'])) {
                        $columns[] = [
                            'id' => 'n' . $nodeId . '_total',
                            'title' => (string) ($spec['totalTitle'] ?? 'Total'),
                            'type' => 'value',
                            'groupId' => $groupId,
                            'visible' => $visible,
                            'source' => ['kind' => 'node', 'node_id' => $nodeId, 'field' => 'obtained']
                        ];
                    }
                    break;

                case 'children':
                    foreach ((array) ($tree[$rootId]['children'] ?? []) as $link) {
                        $childId = (int) $link['child_id'];
                        $child = $tree[$childId];
                        $title = (string) (($link['label'] ?? '') !== '' && $link['label'] !== null ? $link['label'] : $child['name']);

                        if (!empty($spec['expandComponents']) && $child['node_type'] === 'entry') {
                            $groupId = 'n' . $childId;
                            $groups[$groupId] = ['id' => $groupId, 'title' => $title];
                            foreach ($this->componentNames($child) as $name) {
                                $columns[] = [
                                    'id' => 'n' . $childId . '_c_' . $this->slug($name),
                                    'title' => $name,
                                    'type' => 'value',
                                    'groupId' => $groupId,
                                    'visible' => $visible,
                                    'source' => ['kind' => 'component', 'node_id' => $childId, 'component' => $name, 'field' => 'obtained']
                                ];
                            }
                            continue;
                        }

                        $columns[] = [
                            'id' => 'n' . $childId . '_' . (string) ($spec['field'] ?? 'obtained'),
                            'title' => $title,
                            'type' => 'value',
                            'groupId' => '',
                            'visible' => $visible,
                            'source' => ['kind' => 'node', 'node_id' => $childId, 'field' => (string) ($spec['field'] ?? 'obtained')]
                        ];
                    }
                    break;

                default:
                    throw new InvalidArgumentException(sprintf('Unknown exammgmt column type "%s" in the template.', $type));
            }
        }

        return ['columns' => $columns, 'groups' => array_values($groups)];
    }

    /**
     * @param array<string,mixed> $plan
     * @param array<int,array<string,mixed>> $subjects subjectId => attrs, in display order
     * @param array<int,string> $subjectNames
     * @return array{columns:array<int,array<string,mixed>>,groups:array<int,array<string,string>>,rows:array<int,array<string,mixed>>}
     */
    private function fillTable(array $plan, ExamCalculationEngine $engine, array $subjects, array $subjectNames, int $studentId): array
    {
        $rows = [];

        foreach (array_keys($subjects) as $subjectId) {
            $values = [];
            foreach ($plan['columns'] as $column) {
                if ($column['type'] === 'value') {
                    $values[$column['id']] = $this->cell($column['source'], $engine, $subjectId, $studentId);
                }
            }

            $rows[] = [
                'subject' => $subjectNames[$subjectId] ?? ('Subject ' . $subjectId),
                'columns' => $values
            ];
        }

        $columns = array_map(static function (array $column): array {
            unset($column['source']);

            return $column;
        }, $plan['columns']);

        return ['columns' => $columns, 'groups' => $plan['groups'], 'rows' => $rows];
    }

    /**
     * @param array<string,mixed> $source
     */
    private function cell(array $source, ExamCalculationEngine $engine, int $subjectId, int $studentId): string
    {
        $nodeId = (int) $source['node_id'];

        if (!isset($engine->subjects($nodeId)[$subjectId])) {
            return '';
        }

        $result = $engine->subjectResult($nodeId, $subjectId, $studentId);

        if ($source['kind'] === 'component') {
            foreach ($result['parts'] as $part) {
                if (($part['name'] ?? null) !== $source['component']) {
                    continue;
                }
                if ($part['status'] === 'absent') {
                    return 'AB';
                }
                if ($part['status'] === 'exempt') {
                    return '-';
                }

                $value = $source['field'] === 'max' ? $part['max'] : $part['obtained'];

                return $value === null ? '' : $this->number((float) $value);
            }

            return '';
        }

        switch ($source['field']) {
            case 'max':
                return $this->number($result['max']);
            case 'percentage':
                return $this->number($result['percentage']);
            case 'grade':
                return $result['grade'];
            case 'pass':
                return $result['pass'] === null ? '' : ($result['pass'] ? 'Pass' : 'Fail');
            default:
                if ($result['max'] <= 0 && $result['flags']['exempt']) {
                    return '-';
                }
                if ($result['flags']['absent'] && $result['obtained'] <= 0) {
                    return 'AB';
                }

                return $this->number($result['obtained']);
        }
    }

    /**
     * Distinct component names across an entry node's subjects, in order of
     * first appearance - the columns for a "components" spec.
     *
     * @param array<string,mixed> $node
     * @return array<int,string>
     */
    private function componentNames(array $node): array
    {
        $names = [];
        foreach ((array) $node['components'] as $components) {
            foreach ($components as $component) {
                $names[$component['name']] = true;
            }
        }

        return array_keys($names);
    }

    /**
     * @param array<string,mixed> $spec
     * @param array<string,int> $codeToNode
     */
    private function nodeFor(array $spec, array $codeToNode, int $rootId): int
    {
        $code = (string) ($spec['nodeCode'] ?? '');

        if ($code === '') {
            return $rootId;
        }
        if (!isset($codeToNode[$code])) {
            throw new InvalidArgumentException(sprintf('The template refers to exam code "%s", which is not part of this exam\'s tree.', $code));
        }

        return $codeToNode[$code];
    }

    /**
     * @param array<int,array<int,array<string,mixed>>> $bands
     * @return array<int,array{grade:string,min:string,max:string}> highest band first
     */
    private function gradingLegend($scaleId, array $bands): array
    {
        if ($scaleId === null || !isset($bands[(int) $scaleId])) {
            return [];
        }

        $rows = $bands[(int) $scaleId];
        usort($rows, static fn (array $a, array $b): int => (float) $b['min_value'] <=> (float) $a['min_value']);

        return array_map(fn (array $band): array => [
            'grade' => (string) $band['grade_label'],
            'min' => $this->number((float) $band['min_value']),
            'max' => $this->number((float) $band['max_value'])
        ], $rows);
    }

    /**
     * @param array<string,mixed> $exam
     * @param array<int,int> $studentIds
     * @return array<int,array<int,array{area:string,grade:string}>> studentId => rows
     */
    private function coScholasticRows(array $exam, int $branchId, array $studentIds): array
    {
        $areas = $this->ci->ExamMgmtCoScholasticModel->areasForClass($branchId, (int) $exam['class_id']);
        if ($areas === []) {
            return [];
        }

        $marks = $this->ci->ExamMgmtCoScholasticModel->marksForExam((int) $exam['id'], $studentIds);
        $bands = $this->ci->ExamMgmtGradingModel->bandsForScales(array_unique(array_map(static fn (array $a): int => (int) $a['fk_scale_id'], $areas)));

        $rows = [];
        foreach ($studentIds as $studentId) {
            foreach ($areas as $area) {
                $mark = $marks[$studentId][(int) $area['id']] ?? null;
                if ($mark === null) {
                    continue;
                }

                $grade = $mark['grade_label'];
                if ($grade === null && $mark['value'] !== null) {
                    $grade = (new ExamGradeResolver($bands[(int) $area['fk_scale_id']] ?? []))->resolve($mark['value']);
                }
                if ($grade === null || $grade === '') {
                    continue;
                }

                $rows[$studentId][] = ['area' => (string) $area['name'], 'grade' => $grade];
            }
        }

        return $rows;
    }

    private function number(float $value): string
    {
        $text = number_format($value, 2, '.', '');

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    private function slug(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower($text)), '_');
    }
}
