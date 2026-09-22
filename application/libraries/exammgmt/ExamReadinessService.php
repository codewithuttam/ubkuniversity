<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Pre-publish validation for an exam node and everything beneath it -
 * reports every problem at once instead of surfacing as a blank cell or a
 * per-student failure during report generation. Running it when it finds
 * nothing wrong stamps the exam "ready" (there is no separate "mark ready"
 * call); running it when it finds something demotes a stale "ready".
 */
class ExamReadinessService
{
    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->database();
        $this->ci->load->library('reportcard/LegacyExamRepository');
        $this->ci->load->library('exammgmt/ExamTreeService');
        $this->ci->load->library('exammgmt/ExamTreeLoader');
        require_once __DIR__ . '/ExamCalculationEngine.php';
        $this->ci->load->model('exammgmt/ExamMgmtMarksModel', 'ExamMgmtMarksModel');
        $this->ci->load->model('exammgmt/ExamMgmtExamModel', 'ExamMgmtExamModel');
    }

    /**
     * @return array{exam_id:int,status:string,checks:array<string,bool>,issues:array<int,array{type:string,message:string}>}
     */
    public function check(int $examId, int $branchId): array
    {
        $exam = $this->ci->examtreeservice->requireExam($examId, $branchId);
        $loaded = $this->ci->examtreeloader->load($examId, []);
        $tree = $loaded['tree'];

        $issues = [];
        $checks = ['structure' => true, 'students' => true, 'marks' => true, 'template' => true];

        $engine = new ExamCalculationEngine($tree, [], []);
        try {
            $engine->subjects($examId);
        } catch (LogicException $exception) {
            $issues[] = ['type' => 'structure', 'message' => $exception->getMessage()];
        }

        foreach ($tree as $nodeId => $node) {
            $label = sprintf('"%s"', $node['name']);

            if ($node['node_type'] === 'composite') {
                if ($node['children'] === []) {
                    $issues[] = ['type' => 'structure', 'message' => sprintf('%s is a group with no exams inside it.', $label)];
                } elseif ($node['combine_rule'] === 'best_n' && $node['best_n'] > count($node['children'])) {
                    $issues[] = ['type' => 'structure', 'message' => sprintf('%s keeps the best %d but only has %d exam(s).', $label, $node['best_n'], count($node['children']))];
                }
                continue;
            }

            if ($node['subjects'] === []) {
                $issues[] = ['type' => 'structure', 'message' => sprintf('%s has no subjects configured.', $label)];
                continue;
            }

            foreach (array_keys($node['subjects']) as $subjectId) {
                if (empty($node['components'][$subjectId])) {
                    $issues[] = ['type' => 'structure', 'message' => sprintf('%s: subject %d has no components.', $label, $subjectId)];
                }
            }
        }

        $studentIds = $this->ci->legacyexamrepository->activeStudentIds($branchId, (int) $exam['class_id'], (int) $exam['session_id']);
        if ($studentIds === []) {
            $issues[] = ['type' => 'students', 'message' => 'The class has no active students.'];
        } else {
            $filled = $this->ci->ExamMgmtMarksModel->filledCounts($loaded['component_ids'], $studentIds);

            foreach ($tree as $node) {
                foreach ($node['components'] as $subjectId => $components) {
                    foreach ($components as $component) {
                        $missing = count($studentIds) - ($filled[$component['id']] ?? 0);
                        if ($missing > 0) {
                            $issues[] = ['type' => 'marks', 'message' => sprintf(
                                'Marks missing for %d of %d student(s): "%s", subject %d, "%s".',
                                $missing,
                                count($studentIds),
                                $node['name'],
                                $subjectId,
                                $component['name']
                            )];
                        }
                    }
                }
            }
        }

        if ((int) $exam['is_reportable'] === 1) {
            if ($exam['fk_template_id'] === null) {
                $issues[] = ['type' => 'template', 'message' => 'This exam is reportable but no report-card template is chosen.'];
            } elseif ($this->ci->db->from('marksheet_template')->where('id', (int) $exam['fk_template_id'])->count_all_results() === 0) {
                $issues[] = ['type' => 'template', 'message' => sprintf('Report-card template %d no longer exists.', (int) $exam['fk_template_id'])];
            }
        }

        foreach ($issues as $issue) {
            $checks[$issue['type']] = false;
        }

        $ready = $issues === [];

        if ($ready && $exam['status'] === 'draft') {
            $this->ci->ExamMgmtExamModel->setStatus($examId, $branchId, 'ready');
            $exam['status'] = 'ready';
        } elseif (!$ready && $exam['status'] === 'ready') {
            $this->ci->ExamMgmtExamModel->setStatus($examId, $branchId, 'draft');
            $exam['status'] = 'draft';
        }

        return [
            'exam_id' => $examId,
            'status' => $ready ? 'ready' : 'not_ready',
            'exam_status' => (string) $exam['status'],
            'checks' => $checks,
            'issues' => $issues
        ];
    }
}
