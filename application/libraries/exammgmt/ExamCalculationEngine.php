<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/ExamGradeResolver.php';
require_once __DIR__ . '/ExamSubjectType.php';

/**
 * The single calculation engine for every exam pattern. It walks the
 * exam tree (exammgmt_exams + exammgmt_exam_links) and resolves, for one
 * student, a node's per-subject result and overall result. It has no DB
 * or CI dependency: ExamTreeLoader hands it plain arrays, so every rule
 * below is unit-testable against fixtures.
 *
 * Node kinds
 *  - entry:     marks are entered against components. A subject's
 *               obtained = sum of the included components' marks, max =
 *               sum of the included components' max. A bonus component
 *               (is_bonus) adds to obtained but not to max, and the
 *               subject's obtained is then capped at max.
 *  - composite: combines its children per subject, using combine_rule
 *               (sum / average / best_n). Each child's result can first
 *               be rescaled to a fixed number of marks (link.scale_to):
 *               obtained' = obtained / max * scale_to, max' = scale_to.
 *
 * Mark statuses
 *  - present + value: counts.  present + no value: counts 0 and flags
 *    "missing".  absent: counts 0, flags "absent".  exempt: the
 *    component leaves both obtained and max for that student.
 *
 * Values are held at full precision internally and rounded only when
 * returned (node.rounding_decimals), so rounding never compounds through
 * a Term -> Annual chain.
 *
 * Expected shapes (built by ExamTreeLoader):
 *  $tree[nodeId] = [
 *    'id','name','code','node_type','combine_rule','best_n',
 *    'fk_grading_scale_id','pass_percentage','fail_on_subject_fail','rounding_decimals',
 *    'children'   => [['child_id','scale_to','label'], ...] (already ordered),
 *    'subjects'   => [subjectId => ['subject_type','include_in_total','pass_marks']],
 *    'components' => [subjectId => [['id','name','max_marks','pass_marks','include_in_total','is_bonus'?], ...]]
 *  ]
 *  $marks[studentId][componentId] = ['value' => ?float, 'status' => 'present'|'absent'|'exempt']
 *  $bands[scaleId] = [['grade_label','min_value'], ...]
 */
class ExamCalculationEngine
{
    private const MAX_DEPTH = 20;

    /** @var array<int,array<string,mixed>> */
    private array $tree;

    /** @var array<int,array<int,array<string,mixed>>> */
    private array $marks;

    /** @var array<int,ExamGradeResolver> */
    private array $resolvers = [];

    /** @var array<string,array<string,mixed>> memoized raw subject results */
    private array $subjectCache = [];

    /** @var array<int,array<int,array<string,mixed>>> memoized subject lists */
    private array $subjectListCache = [];

    /**
     * @param array<int,array<string,mixed>> $tree
     * @param array<int,array<int,array<string,mixed>>> $marks
     * @param array<int,array<int,array<string,mixed>>> $bands
     */
    public function __construct(array $tree, array $marks, array $bands = [])
    {
        $this->tree = $tree;
        $this->marks = $marks;

        foreach ($bands as $scaleId => $scaleBands) {
            $this->resolvers[(int) $scaleId] = new ExamGradeResolver($scaleBands);
        }
    }

    /**
     * The node's subject list, in display order. An entry node reads its
     * own configured subjects; a composite resolves the union of its
     * children's, in child order.
     *
     * @return array<int,array{subject_type:string,include_in_total:bool,pass_marks:?float}> subjectId => attrs
     */
    public function subjects(int $nodeId): array
    {
        return $this->subjectsAt($nodeId, 0);
    }

    /**
     * @return array<string,mixed> obtained, max, percentage, grade, pass (?bool),
     *         include_in_total, flags {absent,missing,exempt}, parts[]
     */
    public function subjectResult(int $nodeId, int $subjectId, int $studentId): array
    {
        return $this->present($nodeId, $this->rawSubject($nodeId, $subjectId, $studentId, 0));
    }

    /**
     * @return array{obtained:float,max:float,percentage:float,grade:string,result:?string,failed_subjects:array<int,int>}
     */
    public function overall(int $nodeId, int $studentId): array
    {
        $node = $this->node($nodeId);
        $obtained = 0.0;
        $max = 0.0;
        $failed = [];

        foreach ($this->subjects($nodeId) as $subjectId => $attrs) {
            $raw = $this->rawSubject($nodeId, $subjectId, $studentId, 0);

            if ($raw['pass'] === false) {
                $failed[] = $subjectId;
            }

            if (!$attrs['include_in_total'] || $raw['max'] <= 0) {
                continue;
            }

            $obtained += $raw['obtained'];
            $max += $raw['max'];
        }

        $percentage = $max > 0 ? ($obtained / $max) * 100 : 0.0;
        $result = null;

        if ($node['pass_percentage'] !== null) {
            $passed = $percentage >= $node['pass_percentage']
                && !($node['fail_on_subject_fail'] && $failed !== []);
            $result = $passed ? 'Pass' : 'Fail';
        }

        $decimals = $node['rounding_decimals'];

        return [
            'obtained' => round($obtained, $decimals),
            'max' => round($max, $decimals),
            'percentage' => round($percentage, $decimals),
            'grade' => $this->grade($node, $percentage),
            'result' => $result,
            'failed_subjects' => $failed
        ];
    }

    /**
     * Competition ranking (1,1,3) by overall percentage, highest first.
     *
     * @param array<int,int> $studentIds
     * @return array<int,int> studentId => rank
     */
    public function ranks(int $nodeId, array $studentIds): array
    {
        $percentages = [];
        foreach ($studentIds as $studentId) {
            $percentages[$studentId] = $this->overall($nodeId, $studentId)['percentage'];
        }

        arsort($percentages);

        $ranks = [];
        $position = 0;
        $previous = null;
        $currentRank = 0;

        foreach ($percentages as $studentId => $percentage) {
            $position++;
            if ($previous === null || $percentage !== $previous) {
                $currentRank = $position;
            }
            $ranks[$studentId] = $currentRank;
            $previous = $percentage;
        }

        return $ranks;
    }

    /**
     * @return array<string,mixed>
     */
    public function node(int $nodeId): array
    {
        if (!isset($this->tree[$nodeId])) {
            throw new InvalidArgumentException(sprintf('Exam node %d is not in the loaded tree.', $nodeId));
        }

        $node = $this->tree[$nodeId];
        $node['pass_percentage'] = $node['pass_percentage'] !== null ? (float) $node['pass_percentage'] : null;
        $node['rounding_decimals'] = (int) ($node['rounding_decimals'] ?? 2);
        $node['fail_on_subject_fail'] = (bool) ($node['fail_on_subject_fail'] ?? false);

        return $node;
    }

    /**
     * @return array<int,array{subject_type:string,include_in_total:bool,pass_marks:?float}>
     */
    private function subjectsAt(int $nodeId, int $depth): array
    {
        $this->guardDepth($nodeId, $depth);

        if (isset($this->subjectListCache[$nodeId])) {
            return $this->subjectListCache[$nodeId];
        }

        $node = $this->node($nodeId);
        $subjects = [];

        if ($node['node_type'] === 'entry') {
            foreach ((array) ($node['subjects'] ?? []) as $subjectId => $attrs) {
                $subjectType = ExamSubjectType::orDefault($attrs['subject_type'] ?? null);
                $subjects[(int) $subjectId] = [
                    'subject_type' => $subjectType,
                    'include_in_total' => (bool) ($attrs['include_in_total'] ?? true) && ExamSubjectType::countsInTotal($subjectType),
                    'pass_marks' => isset($attrs['pass_marks']) ? (float) $attrs['pass_marks'] : null
                ];
            }
        } else {
            foreach ((array) $node['children'] as $child) {
                foreach ($this->subjectsAt((int) $child['child_id'], $depth + 1) as $subjectId => $attrs) {
                    if (!isset($subjects[$subjectId])) {
                        $subjects[$subjectId] = [
                            'subject_type' => $attrs['subject_type'],
                            'include_in_total' => $attrs['include_in_total'],
                            'pass_marks' => null
                        ];
                    }
                }
            }
        }

        return $this->subjectListCache[$nodeId] = $subjects;
    }

    /**
     * Full-precision, un-rounded subject result (rounding happens in present()).
     *
     * @return array<string,mixed>
     */
    private function rawSubject(int $nodeId, int $subjectId, int $studentId, int $depth): array
    {
        $this->guardDepth($nodeId, $depth);

        $key = $nodeId . ':' . $subjectId . ':' . $studentId;
        if (isset($this->subjectCache[$key])) {
            return $this->subjectCache[$key];
        }

        $node = $this->node($nodeId);
        $result = $node['node_type'] === 'entry'
            ? $this->entrySubject($node, $subjectId, $studentId)
            : $this->compositeSubject($node, $subjectId, $studentId, $depth);

        $result['include_in_total'] = $this->subjectsAt($nodeId, $depth)[$subjectId]['include_in_total'] ?? true;

        return $this->subjectCache[$key] = $result;
    }

    /**
     * @param array<string,mixed> $node
     * @return array<string,mixed>
     */
    private function entrySubject(array $node, int $subjectId, int $studentId): array
    {
        $subjectAttrs = $node['subjects'][$subjectId] ?? [];
        $obtained = 0.0;
        $max = 0.0;
        $parts = [];
        $flags = ['absent' => false, 'missing' => false, 'exempt' => false];
        $ruleCount = 0;
        $ruleFailed = false;
        $hasBonus = false;

        foreach ((array) ($node['components'][$subjectId] ?? []) as $component) {
            $mark = $this->marks[$studentId][(int) $component['id']] ?? ['value' => null, 'status' => 'present'];
            $status = (string) ($mark['status'] ?? 'present');
            $value = $mark['value'] !== null ? (float) $mark['value'] : null;
            $included = (bool) ($component['include_in_total'] ?? true);
            $bonus = (bool) ($component['is_bonus'] ?? false);
            $componentMax = (float) $component['max_marks'];
            $counted = $status === 'exempt' ? null : ($status === 'absent' ? 0.0 : ($value ?? 0.0));

            if ($status === 'absent') {
                $flags['absent'] = true;
            } elseif ($status === 'exempt') {
                $flags['exempt'] = true;
            } elseif ($value === null) {
                $flags['missing'] = true;
            }

            $componentPass = null;
            if (isset($component['pass_marks']) && $component['pass_marks'] !== null && $status !== 'exempt') {
                $componentPass = $counted >= (float) $component['pass_marks'];
                $ruleCount++;
                $ruleFailed = $ruleFailed || !$componentPass;
            }

            if ($included && $status !== 'exempt') {
                $obtained += (float) $counted;
                if ($bonus) {
                    $hasBonus = true;
                } else {
                    $max += $componentMax;
                }
            }

            $parts[] = [
                'component_id' => (int) $component['id'],
                'name' => (string) $component['name'],
                'max' => $componentMax,
                'obtained' => $counted,
                'status' => $status,
                'included' => $included,
                'bonus' => $bonus,
                'pass' => $componentPass
            ];
        }

        if ($hasBonus && $obtained > $max) {
            $obtained = $max;
        }

        $pass = null;
        if (isset($subjectAttrs['pass_marks']) && $subjectAttrs['pass_marks'] !== null && $max > 0) {
            $ruleCount++;
            $ruleFailed = $ruleFailed || $obtained < (float) $subjectAttrs['pass_marks'];
        }
        if ($ruleCount > 0) {
            $pass = !$ruleFailed;
        }

        return [
            'obtained' => $obtained,
            'max' => $max,
            'pass' => $pass,
            'flags' => $flags,
            'parts' => $parts
        ];
    }

    /**
     * @param array<string,mixed> $node
     * @return array<string,mixed>
     */
    private function compositeSubject(array $node, int $subjectId, int $studentId, int $depth): array
    {
        $contributions = [];
        $flags = ['absent' => false, 'missing' => false, 'exempt' => false];

        foreach ((array) $node['children'] as $index => $child) {
            $childId = (int) $child['child_id'];

            if (!isset($this->subjectsAt($childId, $depth + 1)[$subjectId])) {
                continue;
            }

            $childResult = $this->rawSubject($childId, $subjectId, $studentId, $depth + 1);

            if ($childResult['max'] <= 0) {
                $flags['exempt'] = $flags['exempt'] || $childResult['flags']['exempt'];
                continue;
            }

            $scaleTo = isset($child['scale_to']) && $child['scale_to'] !== null ? (float) $child['scale_to'] : null;
            $obtained = $scaleTo !== null ? ($childResult['obtained'] / $childResult['max']) * $scaleTo : $childResult['obtained'];
            $max = $scaleTo !== null ? $scaleTo : $childResult['max'];

            $flags['absent'] = $flags['absent'] || $childResult['flags']['absent'];
            $flags['missing'] = $flags['missing'] || $childResult['flags']['missing'];

            $contributions[] = [
                'order' => $index,
                'node_id' => $childId,
                'label' => (string) ($child['label'] ?? ($this->tree[$childId]['name'] ?? '')),
                'obtained' => $obtained,
                'max' => $max,
                'ratio' => $max > 0 ? $obtained / $max : 0.0
            ];
        }

        $used = $contributions;

        if ($node['combine_rule'] === 'best_n') {
            usort($used, static fn (array $a, array $b): int => [$b['ratio'], $a['order']] <=> [$a['ratio'], $b['order']]);
            $used = array_slice($used, 0, max(1, (int) $node['best_n']));
        }

        $obtained = array_sum(array_column($used, 'obtained'));
        $max = array_sum(array_column($used, 'max'));

        if ($node['combine_rule'] === 'average' && $used !== []) {
            $obtained /= count($used);
            $max /= count($used);
        }

        $pass = null;
        if ($node['pass_percentage'] !== null && $max > 0) {
            $pass = ($obtained / $max) * 100 >= $node['pass_percentage'];
        }

        $usedIds = array_column($used, 'node_id');
        foreach ($contributions as &$contribution) {
            $contribution['counted'] = in_array($contribution['node_id'], $usedIds, true);
        }
        unset($contribution);

        return [
            'obtained' => $obtained,
            'max' => $max,
            'pass' => $pass,
            'flags' => $flags,
            'parts' => $contributions
        ];
    }

    /**
     * @param array<string,mixed> $raw
     * @return array<string,mixed>
     */
    private function present(int $nodeId, array $raw): array
    {
        $node = $this->node($nodeId);
        $decimals = $node['rounding_decimals'];
        $percentage = $raw['max'] > 0 ? ($raw['obtained'] / $raw['max']) * 100 : 0.0;

        $parts = array_map(static function (array $part) use ($decimals): array {
            foreach (['max', 'obtained'] as $field) {
                if (isset($part[$field]) && $part[$field] !== null) {
                    $part[$field] = round((float) $part[$field], $decimals);
                }
            }
            if (isset($part['ratio'])) {
                unset($part['ratio'], $part['order']);
            }

            return $part;
        }, $raw['parts']);

        return [
            'obtained' => round($raw['obtained'], $decimals),
            'max' => round($raw['max'], $decimals),
            'percentage' => round($percentage, $decimals),
            'grade' => $raw['max'] > 0 ? $this->grade($node, $percentage) : '',
            'pass' => $raw['pass'],
            'include_in_total' => $raw['include_in_total'],
            'flags' => $raw['flags'],
            'parts' => $parts
        ];
    }

    /**
     * @param array<string,mixed> $node
     */
    private function grade(array $node, float $percentage): string
    {
        $scaleId = (int) ($node['fk_grading_scale_id'] ?? 0);

        return isset($this->resolvers[$scaleId]) ? $this->resolvers[$scaleId]->resolve($percentage) : '';
    }

    private function guardDepth(int $nodeId, int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw new LogicException(sprintf(
                'Exam tree is nested deeper than %d levels at node %d - a cycle is almost certainly present.',
                self::MAX_DEPTH,
                $nodeId
            ));
        }
    }
}
