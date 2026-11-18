<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Loads one exam node's whole subtree from the DB and reshapes it into the
 * plain arrays ExamCalculationEngine consumes - the only place DB rows
 * become engine input. One query per tree level for edges, one per entry
 * node for its structure, one for all marks, one for all grading bands, so
 * a whole class's report set is calculated from a single load.
 */
class ExamTreeLoader
{
    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('exammgmt/ExamMgmtExamModel', 'ExamMgmtExamModel');
        $this->ci->load->model('exammgmt/ExamMgmtLinkModel', 'ExamMgmtLinkModel');
        $this->ci->load->model('exammgmt/ExamMgmtStructureModel', 'ExamMgmtStructureModel');
        $this->ci->load->model('exammgmt/ExamMgmtMarksModel', 'ExamMgmtMarksModel');
        $this->ci->load->model('exammgmt/ExamMgmtGradingModel', 'ExamMgmtGradingModel');
    }

    /**
     * @param array<int,int>|null $studentIds null = marks for every student
     * @return array{tree:array<int,array<string,mixed>>,marks:array<int,array<int,array<string,mixed>>>,bands:array<int,array<int,array<string,mixed>>>,component_ids:array<int,int>}
     * @throws InvalidArgumentException when the root does not exist
     */
    public function load(int $rootId, ?array $studentIds = null): array
    {
        $nodes = $this->ci->ExamMgmtExamModel->findByIds([$rootId]);
        if (!isset($nodes[$rootId])) {
            throw new InvalidArgumentException(sprintf('Exam %d not found.', $rootId));
        }

        $childrenByParent = [];
        $frontier = [$rootId];
        $seen = [$rootId => true];

        while ($frontier !== []) {
            $next = [];
            foreach ($this->ci->ExamMgmtLinkModel->edgesForParents($frontier) as $edge) {
                $parentId = (int) $edge['fk_parent_id'];
                $childId = (int) $edge['fk_child_id'];
                $childrenByParent[$parentId][] = $edge;

                if (!isset($seen[$childId])) {
                    $seen[$childId] = true;
                    $next[] = $childId;
                }
            }
            $frontier = $next;
        }

        $nodes = $this->ci->ExamMgmtExamModel->findByIds(array_keys($seen));

        $tree = [];
        $componentIds = [];
        $scaleIds = [];

        foreach ($nodes as $nodeId => $row) {
            $node = [
                'id' => $nodeId,
                'name' => (string) $row['name'],
                'code' => (string) $row['code'],
                'node_type' => (string) $row['node_type'],
                'combine_rule' => $row['combine_rule'],
                'best_n' => $row['best_n'] !== null ? (int) $row['best_n'] : null,
                'fk_grading_scale_id' => $row['fk_grading_scale_id'] !== null ? (int) $row['fk_grading_scale_id'] : null,
                'pass_percentage' => $row['pass_percentage'] !== null ? (float) $row['pass_percentage'] : null,
                'fail_on_subject_fail' => (bool) $row['fail_on_subject_fail'],
                'rounding_decimals' => (int) $row['rounding_decimals'],
                'children' => [],
                'subjects' => [],
                'components' => []
            ];

            if ($node['fk_grading_scale_id'] !== null) {
                $scaleIds[$node['fk_grading_scale_id']] = true;
            }

            foreach ($childrenByParent[$nodeId] ?? [] as $edge) {
                $node['children'][] = [
                    'child_id' => (int) $edge['fk_child_id'],
                    'scale_to' => $edge['scale_to'] !== null ? (float) $edge['scale_to'] : null,
                    'label' => $edge['label']
                ];
            }

            if ($node['node_type'] === 'entry') {
                foreach ($this->ci->ExamMgmtStructureModel->subjectsForExam($nodeId) as $subject) {
                    $node['subjects'][(int) $subject['subject_id']] = [
                        'subject_type' => (string) $subject['subject_type'],
                        'include_in_total' => (bool) $subject['include_in_total'],
                        'pass_marks' => $subject['pass_marks'] !== null ? (float) $subject['pass_marks'] : null
                    ];
                }

                foreach ($this->ci->ExamMgmtStructureModel->componentsForExam($nodeId) as $component) {
                    $componentId = (int) $component['id'];
                    $componentIds[$componentId] = $componentId;
                    $node['components'][(int) $component['subject_id']][] = [
                        'id' => $componentId,
                        'name' => (string) $component['name'],
                        'max_marks' => (float) $component['max_marks'],
                        'pass_marks' => $component['pass_marks'] !== null ? (float) $component['pass_marks'] : null,
                        'include_in_total' => (bool) $component['include_in_total'],
                        'is_bonus' => (bool) ($component['is_bonus'] ?? false)
                    ];
                }
            }

            $tree[$nodeId] = $node;
        }

        $bands = [];
        foreach ($this->ci->ExamMgmtGradingModel->bandsForScales(array_keys($scaleIds)) as $scaleId => $scaleBands) {
            $bands[$scaleId] = $scaleBands;
        }

        return [
            'tree' => $tree,
            'marks' => $this->ci->ExamMgmtMarksModel->forComponents(array_values($componentIds), $studentIds),
            'bands' => $bands,
            'component_ids' => array_values($componentIds)
        ];
    }
}
