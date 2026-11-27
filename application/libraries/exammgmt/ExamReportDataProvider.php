<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/ExamCalculationEngine.php';
require_once __DIR__ . '/ExamSubjectType.php';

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
 *   {"type":"average","averageOf":["ID1","ID2"],"decimals":0}
 *                                                        mean of other columns of
 *                                                        the same row (by column id)
 *
 * field = obtained (default) | max | percentage | grade | pass.
 * Columns are expanded from the live exam structure at generation time,
 * so adding a component or an exam to the tree needs no template edit.
 *
 * Which subjects become rows (default: every subject of the report exam):
 *   "subjectType": "Main" | "Additional" | "skill_based" | ...
 *                                      only subjects saved with that type
 *                                      (legacy "major"/"minor" = Main/Additional;
 *                                      the designer saves it as "subject_category")
 *   "subjectsFrom": "MINOR1"           only subjects configured in that
 *                                      exam's subtree
 * Both may be combined. "footerRows" is read by the renderer itself.
 *
 * Besides "tables", the report data carries:
 *   componentTables.CODE  every entry exam's per-subject component marks
 *                         (subjectComponentsTable element)
 *   ptm                   the parent-teacher meeting record (dataListTable)
 *   coScholastic[].category and coScholasticCategories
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
        $this->ci->load->library('ReportCardRenderer');
        $this->ci->load->library('exammgmt/ExamTreeLoader');
        $this->ci->load->model('exammgmt/ExamMgmtExamModel', 'ExamMgmtExamModel');
        $this->ci->load->model('exammgmt/ExamMgmtGradingModel', 'ExamMgmtGradingModel');
        $this->ci->load->model('exammgmt/ExamMgmtCoScholasticModel', 'ExamMgmtCoScholasticModel');
        $this->ci->load->model('exammgmt/ExamMgmtAttendanceModel', 'ExamMgmtAttendanceModel');
        $this->ci->load->model('exammgmt/ExamMgmtPtmModel', 'ExamMgmtPtmModel');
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
        $roster = $this->ci->legacyexamrepository->classSectionRoster($branchId, (int) $exam['class_id'], 0, (int) $exam['session_id']);
        $classIds = array_map(static fn (array $student): int => (int) $student['id'], $roster);
        $sectionOf = array_column($roster, 'section_id', 'id');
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

        $tableConfigs = ReportCardRenderer::tableConfigs((array) ($template['temp_json'] ?? []));
        $termGroups = $this->termGroups($tableConfigs, $loaded['tree'], $codeToNode, $examId);
        $tablePlans = [];
        foreach ($tableConfigs as $key => $config) {
            $tablePlans[(string) $key] = ($config['source'] ?? '') === 'exammgmt'
                ? $this->planTable($config, $loaded['tree'], $codeToNode, $examId, $engine)
                : $this->planLegacyTable($config, $loaded['tree'], $codeToNode, $examId, $engine, $termGroups);
        }

        $school = $this->ci->reportcarddataservice->resolveSchool($branchId, (int) $exam['session_id']);
        $classTeachers = $this->ci->reportcarddataservice->resolveClassTeachers(
            $branchId,
            (int) $exam['class_id'],
            array_map(static fn (int $id): int => (int) ($sectionOf[$id] ?? 0), $studentIds)
        );
        $ranks = $engine->ranks($examId, $rankPool);
        $ptm = $this->ptmRows($examId, $branchId, $studentIds);
        $issueDate = !empty($exam['report_issue_date']) && strtotime((string) $exam['report_issue_date']) !== false
            ? strtotime((string) $exam['report_issue_date'])
            : null;
        $categories = [];
        foreach ($this->ci->ExamMgmtCoScholasticModel->areasForClass($branchId, (int) $exam['class_id']) as $area) {
            if (($area['category_name'] ?? null) !== null && !in_array((string) $area['category_name'], $categories, true)) {
                $categories[] = (string) $area['category_name'];
            }
        }
        $gradingScale = $this->gradingLegend($loaded['tree'][$examId]['fk_grading_scale_id'] ?? null, $loaded['bands']);
        $coScholastic = $this->coScholasticRows($exam, $branchId, $studentIds, $loaded['tree']);
        $notes = $this->ci->ExamMgmtCoScholasticModel->notesForExam($examId, $studentIds);
        $lectureAttendance = ($exam['attendance_mode'] ?? 'none') === 'lecture'
            ? $this->lectureAttendance($exam, $branchId, $studentIds)
            : [];
        $attendance = $this->attendance($exam, $branchId, $studentIds, $notes, $lectureAttendance);

        $nodeRanks = [];
        foreach (array_keys($loaded['tree']) as $nodeId) {
            $nodeRanks[$nodeId] = $nodeId === $examId ? $ranks : $engine->ranks($nodeId, $rankPool);
        }

        $result = [];
        foreach ($studentIds as $studentId) {
            $overall = $engine->overall($examId, $studentId);

            $tables = [];
            foreach ($tablePlans as $key => $plan) {
                $tables[$key] = $this->fillTable($plan, $engine, $subjects, $subjectNames, $studentId);
            }

            $componentTables = [];
            foreach ($loaded['tree'] as $nodeId => $node) {
                if ($node['node_type'] === 'entry') {
                    $componentTables[(string) $node['code']] = $this->componentTable($nodeId, $engine, $subjectNames, $studentId);
                }
            }

            $remark = (string) ($notes[$studentId]['remarks'] ?? '');
            $promotedTo = (string) ($notes[$studentId]['promoted_to'] ?? '');
            $studentAttendance = $attendance[$studentId] ?? ['presentDays' => '', 'workingDays' => '', 'percentage' => ''];

            $result[$studentId] = [
                // The designer offers attendance, the class teacher's remark and
                // the promotion under the student ({{student.attendance.presentDays}},
                // {{student.remarks}}, {{student.promoted_to}}); {{attendance.*}} /
                // {{remarks}} / {{computed.promotedToClass}} stay too.
                'student' => $this->ci->reportcarddataservice->resolveStudent($studentId, $branchId)
                    + ['attendance' => $studentAttendance, 'remarks' => $remark, 'promoted_to' => $promotedTo, 'promotedTo' => $promotedTo],
                'school' => array_merge($school, $classTeachers[(int) ($sectionOf[$studentId] ?? 0)] ?? []),
                'exam' => [
                    'name' => (string) $exam['name'],
                    'code' => (string) $exam['code'],
                    'examType' => (string) $exam['code'],
                    'issueDate' => $issueDate !== null ? date('d-m-Y', $issueDate) : '',
                    'issueDateSlash' => $issueDate !== null ? date('d/m/Y', $issueDate) : '',
                    'workingDays' => isset($exam['report_working_days']) && $exam['report_working_days'] !== null
                        ? $this->number((float) $exam['report_working_days'])
                        : '',
                    'generatedOn' => date('d-m-Y')
                ],
                'tables' => $tables,
                'componentTables' => $componentTables,
                'ptm' => $ptm[$studentId] ?? [],
                'coScholastic' => $coScholastic[$studentId] ?? [],
                'coScholasticCategories' => $categories,
                'coScholasticTerms' => $this->termCodes($loaded['tree'], $examId),
                'gradingScale' => $gradingScale,
                'remarks' => $remark,
                'nodes' => $this->nodeTotals($loaded['tree'], $engine, $nodeRanks, $studentId, $termGroups),
                'attendance' => $studentAttendance,
                'lectureAttendance' => $lectureAttendance[$studentId]['subjects'] ?? [],
                'computed' => [
                    'promotedToClass' => $promotedTo,
                    'overallGrade' => $overall['grade'],
                    'classTeacherRemarks' => $remark
                ],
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

        $rowFilter = $this->rowFilter($config, $codeToNode, $rootId, $engine);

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

                case 'average':
                case 'computed_average':
                    $columns[] = $this->averageColumn(
                        $spec,
                        (string) ($spec['id'] ?? 'average'),
                        (string) ($spec['title'] ?? 'Average'),
                        (string) ($spec['groupId'] ?? ''),
                        $visible
                    );
                    break;

                default:
                    throw new InvalidArgumentException(sprintf('Unknown exammgmt column type "%s" in the template.', $type));
            }
        }

        return ['columns' => $columns, 'groups' => array_values($groups), 'rowFilter' => $rowFilter];
    }

    /**
     * A template authored for the legacy report-card pipeline (column types
     * marks / computed_* with no "source": "exammgmt") is bound to the
     * report exam itself, so an existing template works without re-authoring:
     *
     *   subject                      row label
     *   marks (first visible only)   the exam's marks - kept as the template's
     *                                own single column for a one-component
     *                                entry exam, else one column per component
     *                                (entry) or per child exam (combined),
     *                                under the template's group header
     *   computed_*                   the exam's obtained/max/percentage/grade/pass
     *   computed_average             mean of the row's cells in the columns
     *                                listed in "averageOf" (template column
     *                                ids, e.g. ["obtained","an_assignment"]),
     *                                rounded to "decimals"
     *   anything else (text, ...)    blank
     *
     * A column that carries "nodeCode" (any exam code in the tree) is bound
     * to that exam instead and keeps its own title and place: marks /
     * computed_total_obtained read its obtained marks, computed_total_full /
     * computed_group_full its max, computed_percentage, computed_grade /
     * computed_group_grade and computed_pass_fail the matching field
     * ("field" overrides). So one designer table can show PT1 | HY | PPT2
     * side by side. "subjectType" / "subjectsFrom" filter the rows (see
     * rowFilter()).
     *
     * A column group bound to a term ($termGroups, see termGroups()) reads
     * that term instead of the reported exam - so an annual card's
     * "Half-Yearly" and "Annual" groups each print their own term:
     *
     *   marks                        the term's child exams, one per column in
     *                                order when the group has exactly as many
     *                                marks columns as the term has child exams
     *                                (designer titles kept), else the group's
     *                                first marks column expands as above
     *   computed_*                   the term's obtained/max/percentage/grade/pass
     *
     * Ungrouped computed_* columns still read the reported exam (the annual
     * total). Hidden columns stay hidden, exactly as the renderer already
     * treats them.
     *
     * @param array<string,mixed> $config
     * @param array<int,array<string,mixed>> $tree
     * @param array<string,int> $codeToNode
     * @param array<string,int> $termGroups groupId => term exam id
     * @return array{columns:array<int,array<string,mixed>>,groups:array<int,array{id:string,title:string}>,rowFilter:array<string,mixed>}
     */
    private function planLegacyTable(array $config, array $tree, array $codeToNode, int $rootId, ExamCalculationEngine $engine, array $termGroups = []): array
    {
        $fields = [
            'computed_total_obtained' => 'obtained',
            'computed_total_full' => 'max',
            'computed_percentage' => 'percentage',
            'computed_grade' => 'grade',
            'computed_pass_fail' => 'pass',
            'computed_group_full' => 'max',
            'computed_group_grade' => 'grade'
        ];

        $templateGroups = [];
        foreach ((array) ($config['groups'] ?? []) as $group) {
            $templateGroups[(string) ($group['id'] ?? '')] = (string) ($group['title'] ?? '');
        }

        $columns = [];
        $marksPlaced = false;
        $rowFilter = $this->rowFilter($config, $codeToNode, $rootId, $engine);
        $rowSubjectIds = $this->filteredSubjectIds($engine->subjects($rootId), $rowFilter);

        // Per term group: how many marks columns the designer drew, and the
        // term's child exams that hold this table's subjects.
        $termMarksCount = [];
        foreach ((array) ($config['columns'] ?? []) as $legacy) {
            $groupId = (string) ($legacy['groupId'] ?? '');
            if (($legacy['visible'] ?? true) !== false && ($legacy['type'] ?? '') === 'marks'
                && (string) ($legacy['nodeCode'] ?? '') === '' && isset($termGroups[$groupId])) {
                $termMarksCount[$groupId] = ($termMarksCount[$groupId] ?? 0) + 1;
            }
        }
        $termChildren = [];
        foreach (array_keys($termMarksCount) as $groupId) {
            $termChildren[$groupId] = array_values(array_filter(
                (array) ($tree[$termGroups[$groupId]]['children'] ?? []),
                static fn (array $link): bool => array_intersect(array_keys($engine->subjects((int) $link['child_id'])), $rowSubjectIds) !== []
            ));
        }
        $termMarksSeen = [];
        // template column id => ids of the planned columns it became (a
        // marks column can expand to several), for averageOf references.
        $produced = [];
        $previous = null;

        foreach ((array) ($config['columns'] ?? []) as $legacy) {
            if ($previous !== null) {
                $produced[$previous[0]] = array_column(array_slice($columns, $previous[1]), 'id');
                $previous = null;
            }
            if (($legacy['visible'] ?? true) === false) {
                continue;
            }

            $type = (string) ($legacy['type'] ?? '');
            $id = (string) ($legacy['id'] ?? $type);
            $title = (string) ($legacy['title'] ?? '');
            $groupId = (string) ($legacy['groupId'] ?? '');
            $termId = $termGroups[$groupId] ?? null;
            $previous = [$id, count($columns)];

            if ($type === 'computed_average') {
                $columns[] = $this->averageColumn($legacy, $id, $title, $groupId, true);
                continue;
            }

            if ($type === 'subject') {
                $columns[] = ['id' => $id, 'title' => $title !== '' ? $title : 'Subject', 'type' => 'subject', 'groupId' => '', 'visible' => true];
                continue;
            }

            if ((string) ($legacy['nodeCode'] ?? '') !== '') {
                $columns[] = [
                    'id' => $id,
                    'title' => $title,
                    'type' => 'value',
                    'groupId' => $groupId,
                    'visible' => true,
                    'source' => [
                        'kind' => 'node',
                        'node_id' => $this->nodeFor($legacy, $codeToNode, $rootId),
                        'field' => (string) ($legacy['field'] ?? $fields[$type] ?? 'obtained')
                    ]
                ];
                continue;
            }

            if ($type === 'marks' && $termId !== null) {
                $position = $termMarksSeen[$groupId] = ($termMarksSeen[$groupId] ?? -1) + 1;
                if (count($termChildren[$groupId]) === $termMarksCount[$groupId]) {
                    $columns[] = [
                        'id' => $id,
                        'title' => $title,
                        'type' => 'value',
                        'groupId' => $groupId,
                        'visible' => true,
                        'source' => ['kind' => 'node', 'node_id' => (int) $termChildren[$groupId][$position]['child_id'], 'field' => 'obtained']
                    ];
                } elseif ($position === 0) {
                    array_push($columns, ...$this->legacyMarksColumns($tree, $termId, $id, $title, $groupId, $engine, $rowSubjectIds));
                }
                continue;
            }

            if ($type === 'marks') {
                if (!$marksPlaced) {
                    $marksPlaced = true;
                    array_push($columns, ...$this->legacyMarksColumns($tree, $rootId, $id, $title, $groupId, $engine, $rowSubjectIds));
                }
                continue;
            }

            $columns[] = [
                'id' => $id,
                'title' => $title,
                'type' => 'value',
                'groupId' => $groupId,
                'visible' => true,
                'source' => isset($fields[$type])
                    ? ['kind' => 'node', 'node_id' => $termId ?? $rootId, 'field' => $fields[$type]]
                    : ['kind' => 'blank']
            ];
        }
        if ($previous !== null) {
            $produced[$previous[0]] = array_column(array_slice($columns, $previous[1]), 'id');
        }

        foreach ($columns as &$column) {
            if (($column['source']['kind'] ?? '') === 'average') {
                $column['source']['of'] = array_map(
                    static fn (array $ref): array => $produced[$ref[0]] ?? $ref,
                    $column['source']['of']
                );
            }
        }
        unset($column);

        $groups = [];
        foreach ($columns as $column) {
            $groupId = $column['groupId'];
            if ($groupId !== '' && !isset($groups[$groupId])) {
                $groups[$groupId] = ['id' => $groupId, 'title' => $templateGroups[$groupId] ?? ''];
            }
        }

        return [
            'columns' => $columns,
            'groups' => array_values($groups),
            'rowFilter' => $rowFilter
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $subjects subjectId => attrs
     * @param array{subject_type:?string,subject_ids:?array<int,int>} $filter
     * @return array<int,int>
     */
    private function filteredSubjectIds(array $subjects, array $filter): array
    {
        $ids = [];
        foreach ($subjects as $subjectId => $attrs) {
            if ($filter['subject_type'] !== null && ExamSubjectType::orDefault($attrs['subject_type'] ?? null) !== $filter['subject_type']) {
                continue;
            }
            if ($filter['subject_ids'] !== null && !in_array($subjectId, $filter['subject_ids'], true)) {
                continue;
            }
            $ids[] = (int) $subjectId;
        }

        return $ids;
    }

    /**
     * Which subjects become a table's rows (default: every subject):
     *   "subjectType": "Main" | "Additional" | ...   only subjects saved
     *                                      with that type (legacy "major"/"minor" accepted;
     *                                      "subject_category" / "subjectCategory" are aliases)
     *   "subjectsFrom": "MINOR1"           only subjects configured in that
     *                                      exam's subtree
     *
     * @param array<string,mixed> $config
     * @param array<string,int> $codeToNode
     * @return array{subject_type:?string,subject_ids:?array<int,int>}
     */
    private function rowFilter(array $config, array $codeToNode, int $rootId, ExamCalculationEngine $engine): array
    {
        $subjectType = '';
        foreach (['subjectType', 'subject_category', 'subjectCategory'] as $key) {
            if (trim((string) ($config[$key] ?? '')) !== '') {
                $subjectType = trim((string) $config[$key]);
                break;
            }
        }
        if ($subjectType !== '') {
            $normalized = ExamSubjectType::normalize($subjectType);
            if ($normalized === null) {
                throw new InvalidArgumentException(sprintf('The template\'s subjectType must be one of %s, not "%s".', ExamSubjectType::allowedList(), $subjectType));
            }
            $subjectType = $normalized;
        }
        $subjectsFrom = null;
        if ((string) ($config['subjectsFrom'] ?? '') !== '') {
            $subjectsFrom = $this->nodeFor(['nodeCode' => (string) $config['subjectsFrom']], $codeToNode, $rootId);
        }

        return [
            'subject_type' => $subjectType !== '' ? $subjectType : null,
            'subject_ids' => $subjectsFrom !== null ? array_keys($engine->subjects($subjectsFrom)) : null
        ];
    }

    /**
     * Binds the template's column groups to the terms of the reported exam,
     * once for the whole template so every table on the card agrees:
     *
     *  - a group carrying "nodeCode" (tableConfigs ... groups[].nodeCode)
     *    reads that exam, whatever the tree looks like
     *  - otherwise, when every child of the reported exam is itself a
     *    combined exam (ANNUAL = First Term + Second Term), the groups used by
     *    marks / computed_* columns are matched to those children in order:
     *    group displayOrder, then first use. The designer's "Half-Yearly" and
     *    "Annual" groups therefore become term 1 and term 2.
     *
     * A reported exam with entry children (a Half-Yearly card) binds no group
     * by position, so its groups keep reading the reported exam as before.
     *
     * @param array<string,array<string,mixed>> $tableConfigs
     * @param array<int,array<string,mixed>> $tree
     * @param array<string,int> $codeToNode
     * @return array<string,int> groupId => exam id
     */
    private function termGroups(array $tableConfigs, array $tree, array $codeToNode, int $rootId): array
    {
        $bound = [];
        $used = [];

        foreach ($tableConfigs as $config) {
            if (($config['source'] ?? '') === 'exammgmt') {
                continue;
            }

            $order = [];
            foreach (array_values(array_filter((array) ($config['groups'] ?? []), 'is_array')) as $index => $group) {
                $groupId = (string) ($group['id'] ?? '');
                if ($groupId === '') {
                    continue;
                }
                $order[$groupId] = (float) ($group['displayOrder'] ?? $index);
                if ((string) ($group['nodeCode'] ?? '') !== '' && !isset($bound[$groupId])) {
                    $bound[$groupId] = $this->nodeFor($group, $codeToNode, $rootId);
                }
            }

            foreach ((array) ($config['columns'] ?? []) as $column) {
                $groupId = (string) ($column['groupId'] ?? '');
                $type = (string) ($column['type'] ?? '');
                if (
                    $groupId === '' || isset($used[$groupId]) || ($column['visible'] ?? true) === false
                    || (string) ($column['nodeCode'] ?? '') !== ''
                    || ($type !== 'marks' && !str_starts_with($type, 'computed_'))
                ) {
                    continue;
                }
                $used[$groupId] = [$order[$groupId] ?? PHP_INT_MAX, count($used)];
            }
        }

        $terms = array_values(array_diff($this->termIds($tree, $rootId), $bound));
        uasort($used, static fn (array $a, array $b): int => $a <=> $b);

        foreach (array_keys($used) as $groupId) {
            if ($terms === []) {
                break;
            }
            if (!isset($bound[(string) $groupId])) {
                $bound[(string) $groupId] = array_shift($terms);
            }
        }

        return $bound;
    }

    /**
     * The reported exam's terms: its children, in order, when every one of
     * them is a combined exam - else none.
     *
     * @param array<int,array<string,mixed>> $tree
     * @return array<int,int>
     */
    private function termIds(array $tree, int $rootId): array
    {
        $root = $tree[$rootId] ?? null;
        if ($root === null || $root['node_type'] !== 'composite' || empty($root['children'])) {
            return [];
        }

        $ids = [];
        foreach ((array) $root['children'] as $link) {
            $childId = (int) $link['child_id'];
            if (($tree[$childId]['node_type'] ?? '') !== 'composite') {
                return [];
            }
            $ids[] = $childId;
        }

        return $ids;
    }

    /**
     * {{coScholasticTerms}} - the terms' exam codes, in order. A
     * gradeSubjectTable column whose key is not a grade key reads them by
     * position (second column = first term, ...).
     *
     * @param array<int,array<string,mixed>> $tree
     * @return array<int,string>
     */
    private function termCodes(array $tree, int $rootId): array
    {
        return array_map(static fn (int $id): string => (string) $tree[$id]['code'], $this->termIds($tree, $rootId));
    }

    /**
     * A combined exam expands to one column per child exam - except a child
     * that holds none of this table's subjects (e.g. a "Minor Subject"
     * exam under a Main-subjects table), which would only print a blank
     * column the template never drew.
     *
     * @param array<int,array<string,mixed>> $tree
     * @param array<int,int> $rowSubjectIds subjects that become this table's rows
     * @return array<int,array<string,mixed>>
     */
    private function legacyMarksColumns(array $tree, int $rootId, string $id, string $title, string $groupId, ExamCalculationEngine $engine, array $rowSubjectIds): array
    {
        $root = $tree[$rootId];

        if ($root['node_type'] === 'entry') {
            $names = $this->componentNames($root);
            if (count($names) <= 1) {
                return [[
                    'id' => $id,
                    'title' => $title,
                    'type' => 'value',
                    'groupId' => $groupId,
                    'visible' => true,
                    'source' => ['kind' => 'node', 'node_id' => $rootId, 'field' => 'obtained']
                ]];
            }

            return array_map(fn (string $name): array => [
                'id' => 'n' . $rootId . '_c_' . $this->slug($name),
                'title' => $name,
                'type' => 'value',
                'groupId' => $groupId,
                'visible' => true,
                'source' => ['kind' => 'component', 'node_id' => $rootId, 'component' => $name, 'field' => 'obtained']
            ], $names);
        }

        $columns = [];
        foreach ((array) ($root['children'] ?? []) as $link) {
            $childId = (int) $link['child_id'];
            if (array_intersect(array_keys($engine->subjects($childId)), $rowSubjectIds) === []) {
                continue;
            }
            $columns[] = [
                'id' => 'n' . $childId . '_obtained',
                'title' => (string) (($link['label'] ?? '') !== '' ? $link['label'] : $tree[$childId]['name']),
                'type' => 'value',
                'groupId' => $groupId,
                'visible' => true,
                'source' => ['kind' => 'node', 'node_id' => $childId, 'field' => 'obtained']
            ];
        }

        return $columns;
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
        $filter = $plan['rowFilter'] ?? ['subject_type' => null, 'subject_ids' => null];

        foreach ($this->filteredSubjectIds($subjects, $filter) as $subjectId) {
            $values = [];
            foreach ($plan['columns'] as $column) {
                if ($column['type'] === 'value' && $column['source']['kind'] !== 'average') {
                    $values[$column['id']] = $this->cell($column['source'], $engine, $subjectId, $studentId);
                }
            }
            // Averages read the cells above, so they go last whatever their position.
            foreach ($plan['columns'] as $column) {
                if ($column['type'] === 'value' && $column['source']['kind'] === 'average') {
                    $values[$column['id']] = $this->averageCell($column['source'], $values);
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
     * A column averaging other columns of the same row. "of" holds, per
     * referenced column id, the planned column ids it stands for (just
     * itself until a legacy marks column expands to several).
     *
     * @param array<string,mixed> $spec
     * @return array<string,mixed>
     */
    private function averageColumn(array $spec, string $id, string $title, string $groupId, bool $visible): array
    {
        $refs = array_values(array_filter(
            array_map('strval', (array) ($spec['averageOf'] ?? [])),
            static fn (string $ref): bool => $ref !== '' && $ref !== $id
        ));

        return [
            'id' => $id,
            'title' => $title !== '' ? $title : 'Average',
            'type' => 'value',
            'groupId' => $groupId,
            'visible' => $visible,
            'source' => [
                'kind' => 'average',
                'of' => array_map(static fn (string $ref): array => [$ref], $refs),
                'decimals' => max(0, min(4, (int) ($spec['decimals'] ?? 0)))
            ]
        ];
    }

    /**
     * Mean of the referenced cells. A referenced column that expanded to
     * several cells counts as their sum. "AB" counts as 0; a blank or
     * exempt ("-") reference is left out of the mean.
     *
     * @param array<string,mixed> $source
     * @param array<string,string> $values column id => cell already filled
     */
    private function averageCell(array $source, array $values): string
    {
        $sum = 0.0;
        $count = 0;

        foreach ($source['of'] as $ids) {
            $total = null;
            foreach ($ids as $id) {
                $cell = trim((string) ($values[$id] ?? ''));
                if (is_numeric($cell)) {
                    $total = ($total ?? 0.0) + (float) $cell;
                } elseif (strtoupper($cell) === 'AB') {
                    $total = $total ?? 0.0;
                }
            }
            if ($total !== null) {
                $sum += $total;
                $count++;
            }
        }

        if ($count === 0) {
            return '';
        }

        return $this->number(round($sum / $count, (int) $source['decimals']));
    }

    /**
     * @param array<string,mixed> $source
     */
    private function cell(array $source, ExamCalculationEngine $engine, int $subjectId, int $studentId): string
    {
        if ($source['kind'] === 'blank') {
            return '';
        }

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
     * One entry exam's marks broken down by component, per subject, in
     * subject order - the data behind a subjectComponentsTable element
     * (e.g. CBSE "Details of Internal Assessment": one box per subject,
     * one row per skill, then the subject total).
     *
     * @param array<int,string> $subjectNames
     * @return array<int,array<string,mixed>>
     */
    private function componentTable(int $nodeId, ExamCalculationEngine $engine, array $subjectNames, int $studentId): array
    {
        $subjects = [];

        foreach ($engine->subjects($nodeId) as $subjectId => $attrs) {
            $result = $engine->subjectResult($nodeId, $subjectId, $studentId);
            $rows = [];

            foreach ($result['parts'] as $part) {
                if ($part['status'] === 'absent') {
                    $value = 'AB';
                } elseif ($part['status'] === 'exempt') {
                    $value = '-';
                } else {
                    $value = $part['obtained'] === null ? '' : $this->number((float) $part['obtained']);
                }

                $rows[] = [
                    'name' => (string) $part['name'],
                    'max' => $this->number((float) $part['max']),
                    'obtained' => $value,
                    'bonus' => (bool) ($part['bonus'] ?? false),
                    'included' => (bool) ($part['included'] ?? true)
                ];
            }

            $subjects[] = [
                'subjectId' => $subjectId,
                'subject' => $subjectNames[$subjectId] ?? ('Subject ' . $subjectId),
                'subjectType' => ExamSubjectType::orDefault($attrs['subject_type'] ?? null),
                'rows' => $rows,
                'obtained' => $result['max'] <= 0 && $result['flags']['exempt'] ? '-' : $this->number($result['obtained']),
                'max' => $this->number($result['max']),
                'grade' => $result['grade']
            ];
        }

        return $subjects;
    }

    /**
     * @param array<int,int> $studentIds
     * @return array<int,array<int,array{date:string,dateYmd:string,title:string,attended:string}>> studentId => rows
     */
    private function ptmRows(int $examId, int $branchId, array $studentIds): array
    {
        $meetings = $this->ci->ExamMgmtPtmModel->meetingsForExam($examId, $branchId);
        if ($meetings === []) {
            return [];
        }

        $attendance = $this->ci->ExamMgmtPtmModel->attendance(array_column($meetings, 'id'), $studentIds);

        $rows = [];
        foreach ($studentIds as $studentId) {
            foreach ($meetings as $meeting) {
                $attended = $attendance[$studentId][$meeting['id']] ?? null;
                $rows[$studentId][] = [
                    'date' => date('d/m/Y', (int) strtotime($meeting['meeting_date'])),
                    'dateYmd' => $meeting['meeting_date'],
                    'title' => (string) ($meeting['title'] ?? ''),
                    'attended' => $attended === null ? '' : ($attended ? 'YES' : 'NO')
                ];
            }
        }

        return $rows;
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
     * {{nodes.CODE.*}} - the same totals as {{overall.*}} for every exam
     * in the reported exam's tree, so an annual card can print each term's
     * TOTAL / % / grade in its footer.
     *
     * A column group bound to a term (see termGroups()) is also listed under
     * its group id, so {{nodes.half_yearly.obtained}} reads whichever exam
     * that group prints, whatever the school coded it. A real exam code
     * always wins over a group id.
     *
     * @param array<int,array<string,mixed>> $tree
     * @param array<int,array<int,int>> $nodeRanks nodeId => studentId => rank
     * @param array<string,int> $termGroups groupId => term exam id
     * @return array<string,array<string,mixed>> exam code / group id => totals
     */
    private function nodeTotals(
        array $tree,
        ExamCalculationEngine $engine,
        array $nodeRanks,
        int $studentId,
        array $termGroups = []
    ): array {
        $nodes = [];
        $byId = [];
        foreach ($tree as $nodeId => $node) {
            if ($engine->subjects($nodeId) === []) {
                continue;
            }

            $overall = $engine->overall($nodeId, $studentId);
            $nodes[(string) $node['code']] = $byId[$nodeId] = [
                'name' => (string) $node['name'],
                'obtained' => $overall['obtained'],
                'fullMarks' => $overall['max'],
                'percentage' => $overall['percentage'],
                'grade' => $overall['grade'],
                'result' => (string) ($overall['result'] ?? ''),
                'rank' => $nodeRanks[$nodeId][$studentId] ?? ''
            ];
        }

        foreach ($termGroups as $groupId => $nodeId) {
            if (!isset($nodes[(string) $groupId]) && isset($byId[$nodeId])) {
                $nodes[(string) $groupId] = $byId[$nodeId];
            }
        }

        return $nodes;
    }

    /**
     * One row per co-scholastic area: "area", "grade" (entered against the
     * reported exam) and one key per exam code in its tree holding the grade
     * entered against that exam - so a gradeSubjectTable column keyed
     * "TERM1" / "TERM2" prints each term's grade on an annual card. An area
     * is listed when any of those exams has a grade for it.
     *
     * @param array<string,mixed> $exam
     * @param array<int,int> $studentIds
     * @param array<int,array<string,mixed>> $tree
     * @return array<int,array<int,array<string,string>>> studentId => rows
     */
    private function coScholasticRows(array $exam, int $branchId, array $studentIds, array $tree): array
    {
        $areas = $this->ci->ExamMgmtCoScholasticModel->areasForClass($branchId, (int) $exam['class_id']);
        if ($areas === []) {
            return [];
        }

        $rootId = (int) $exam['id'];
        $marks = $this->ci->ExamMgmtCoScholasticModel->marksForExams(array_map('intval', array_keys($tree)), $studentIds);
        $bands = $this->ci->ExamMgmtGradingModel->bandsForScales(array_unique(array_map(static fn (array $a): int => (int) $a['fk_scale_id'], $areas)));

        $rows = [];
        foreach ($studentIds as $studentId) {
            foreach ($areas as $area) {
                $resolver = new ExamGradeResolver($bands[(int) $area['fk_scale_id']] ?? []);
                $row = ['area' => (string) $area['name'], 'grade' => '', 'category' => (string) ($area['category_name'] ?? '')];
                $any = false;

                foreach ($tree as $nodeId => $node) {
                    $grade = $this->areaGrade($marks[$nodeId][$studentId][(int) $area['id']] ?? null, $resolver);
                    if ($grade === '') {
                        continue;
                    }
                    $any = true;
                    if ((int) $nodeId === $rootId) {
                        $row['grade'] = $grade;
                    }
                    $row[(string) $node['code']] = $grade;
                }

                if ($any) {
                    $rows[$studentId][] = $row;
                }
            }
        }

        return $rows;
    }

    /**
     * @param array{value:?float,grade_label:?string}|null $mark
     */
    private function areaGrade(?array $mark, ExamGradeResolver $resolver): string
    {
        if ($mark === null) {
            return '';
        }

        $grade = $mark['grade_label'];
        if ($grade === null && $mark['value'] !== null) {
            $grade = $resolver->resolve($mark['value']);
        }

        return (string) ($grade ?? '');
    }

    /**
     * {{attendance.presentDays|workingDays|percentage}} (also under
     * {{student.attendance.*}}) per the exam's attendance_mode: none = blank
     * (workingDays = the exam's report_working_days), manual = the figures
     * typed in with the remark (workingDays falls back to the exam's
     * report_working_days), auto = counted from the attendance register
     * (report_working_days, when set, replaces the counted working days) over
     * attendance_from..attendance_to (defaults: session start ..
     * exam_date_end, else session end; never past today), lecture = lectures
     * attended / lectures held from subject-wise attendance over the same
     * period (presentDays = attended, workingDays = held).
     *
     * @param array<string,mixed> $exam
     * @param array<int,int> $studentIds
     * @param array<int,array<string,mixed>> $notes
     * @param array<int,array{attended:int,held:int,subjects:list<array<string,mixed>>}> $lecture
     * @return array<int,array{presentDays:string,workingDays:string,percentage:string}>
     */
    private function attendance(array $exam, int $branchId, array $studentIds, array $notes, array $lecture = []): array
    {
        $mode = (string) ($exam['attendance_mode'] ?? 'none');
        // The exam's own working days (report settings) - one figure for the
        // whole class. Manual: a student's own working days still win. Auto:
        // it overrides the register's count. None: it is printed on its own.
        $examWorkingDays = isset($exam['report_working_days']) && $exam['report_working_days'] !== null
            ? (float) $exam['report_working_days']
            : null;
        $figures = [];

        if ($mode === 'manual') {
            foreach ($studentIds as $studentId) {
                $figures[$studentId] = [$notes[$studentId]['days_present'] ?? null, $notes[$studentId]['working_days'] ?? $examWorkingDays];
            }
        } elseif ($mode === 'lecture') {
            foreach ($studentIds as $studentId) {
                $figures[$studentId] = isset($lecture[$studentId]) && $lecture[$studentId]['held'] > 0
                    ? [$lecture[$studentId]['attended'], (float) $lecture[$studentId]['held']]
                    : [null, null];
            }
        } elseif ($mode === 'auto') {
            [$from, $to] = $this->attendancePeriod($exam, $branchId);
            $totals = $from !== null && $to !== null && $from <= $to
                ? $this->ci->ExamMgmtAttendanceModel->totals($branchId, (int) $exam['session_id'], $studentIds, $from, $to)
                : [];
            foreach ($studentIds as $studentId) {
                $figures[$studentId] = isset($totals[$studentId])
                    ? [$totals[$studentId]['present'], $examWorkingDays ?? (float) $totals[$studentId]['working']]
                    : [null, $examWorkingDays];
            }
        } elseif ($examWorkingDays !== null) {
            foreach ($studentIds as $studentId) {
                $figures[$studentId] = [null, $examWorkingDays];
            }
        }

        $result = [];
        foreach ($figures as $studentId => [$present, $working]) {
            $result[$studentId] = [
                'presentDays' => $present === null ? '' : $this->number((float) $present),
                'workingDays' => $working === null ? '' : $this->number((float) $working),
                'percentage' => $present !== null && $working !== null && $working > 0
                    ? $this->number(((float) $present / (float) $working) * 100)
                    : ''
            ];
        }

        return $result;
    }

    /**
     * Subject-wise (lecture) attendance for attendance_mode = 'lecture', over
     * the same period as 'auto'. {{lectureAttendance}} is one row per subject:
     * {subjectId, subject, held, attended, percentage}.
     *
     * @param array<string,mixed> $exam
     * @param array<int,int> $studentIds
     * @return array<int,array{attended:int,held:int,subjects:list<array<string,mixed>>}>
     */
    private function lectureAttendance(array $exam, int $branchId, array $studentIds): array
    {
        [$from, $to] = $this->attendancePeriod($exam, $branchId);
        if ($from === null || $to === null || $from > $to) {
            return [];
        }
        require_once APPPATH . 'libraries/subject_attendance/SubjectAttendanceCalculator.php';
        $this->ci->load->model('SubjectAttendanceModel');
        $this->ci->load->config('subject_attendance', true);
        $calculator = new SubjectAttendanceCalculator(
            (array) $this->ci->config->item('statuses', 'subject_attendance')
        );

        $counts = [];
        $subjectIds = [];
        $rows = $this->ci->SubjectAttendanceModel->studentStatusCounts(
            $branchId,
            (int) $exam['session_id'],
            array_map('intval', $studentIds),
            $from,
            $to
        );
        foreach ($rows as $row) {
            $counts[$row['student_id']][$row['subject_id']][$row['status']] = $row['total'];
            $subjectIds[$row['subject_id']] = true;
        }
        $names = $this->ci->SubjectAttendanceModel->subjectNames(array_keys($subjectIds));

        $result = [];
        foreach ($counts as $studentId => $bySubject) {
            $held = 0;
            $attended = 0;
            $subjects = [];
            foreach ($bySubject as $subjectId => $statusCounts) {
                $total = $calculator->totals($statusCounts);
                $held += $total['held'];
                $attended += $total['attended'];
                $percent = $calculator->percent($total['attended'], $total['held']);
                $subjects[] = [
                    'subjectId' => $subjectId,
                    'subject' => $names[$subjectId] ?? ('Subject ' . $subjectId),
                    'held' => (string) $total['held'],
                    'attended' => (string) $total['attended'],
                    'percentage' => $percent === null ? '' : $this->number($percent)
                ];
            }
            usort($subjects, static fn (array $a, array $b): int => strcmp($a['subject'], $b['subject']));
            $result[$studentId] = ['attended' => $attended, 'held' => $held, 'subjects' => $subjects];
        }

        return $result;
    }

    /**
     * @param array<string,mixed> $exam
     * @return array{0:?string,1:?string} from, to (Y-m-d)
     */
    private function attendancePeriod(array $exam, int $branchId): array
    {
        $session = $this->ci->ExamMgmtAttendanceModel->sessionDates($branchId, (int) $exam['session_id']);

        $from = !empty($exam['attendance_from']) ? (string) $exam['attendance_from'] : ($session['start_date'] ?? null);
        $to = !empty($exam['attendance_to'])
            ? (string) $exam['attendance_to']
            : (!empty($exam['exam_date_end']) ? (string) $exam['exam_date_end'] : ($session['end_date'] ?? null));

        if ($to !== null && $to > date('Y-m-d')) {
            $to = date('Y-m-d');
        }

        return [$from, $to];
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
