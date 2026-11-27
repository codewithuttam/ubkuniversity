<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/ExamSubjectType.php';

/**
 * An entry exam's subject list and each subject's mark components.
 *
 * Every subject always has >= 1 component: a school that does not use
 * sub-marks just gives a subject one max_marks, and a single default
 * "Total" component is created for it - so marks always have exactly one
 * shape. Dropping a subject or component that already has marks is
 * refused (exammgmt_marks cascades on component delete).
 */
class ExamStructureService
{
    public const DEFAULT_COMPONENT_NAME = 'Total';

    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->library('reportcard/LegacyExamRepository');
        $this->ci->load->library('exammgmt/ExamTreeService');
        $this->ci->load->model('exammgmt/ExamMgmtStructureModel', 'ExamMgmtStructureModel');
        $this->ci->load->model('exammgmt/ExamMgmtMarksModel', 'ExamMgmtMarksModel');
    }

    /**
     * Every subject of the exam's class, flagged with whether this exam
     * covers it, plus that subject's components.
     *
     * @return array<int,array<string,mixed>>
     */
    public function subjects(int $examId, int $branchId): array
    {
        $exam = $this->requireEntry($examId, $branchId);

        $configured = [];
        foreach ($this->ci->ExamMgmtStructureModel->subjectsForExam($examId) as $row) {
            $configured[(int) $row['subject_id']] = $row;
        }

        $components = [];
        foreach ($this->ci->ExamMgmtStructureModel->componentsForExam($examId) as $row) {
            $components[(int) $row['subject_id']][] = $this->presentComponent($row);
        }

        $result = [];
        foreach ($this->ci->legacyexamrepository->classSubjects($branchId, (int) $exam['class_id']) as $subject) {
            $row = $configured[$subject['id']] ?? null;
            $subjectType = ExamSubjectType::orDefault($row['subject_type'] ?? $subject['subject_type']);
            $result[] = [
                'subject_id' => $subject['id'],
                'subject_name' => $subject['name'],
                'is_applicable' => $row !== null,
                'subject_type' => $subjectType,
                'include_in_total' => ($row === null || (bool) $row['include_in_total']) && ExamSubjectType::countsInTotal($subjectType),
                'pass_marks' => $row !== null && $row['pass_marks'] !== null ? (float) $row['pass_marks'] : null,
                'max_marks' => array_sum(array_map(
                    static fn (array $c): float => $c['include_in_total'] && !$c['is_bonus'] ? $c['max_marks'] : 0.0,
                    $components[$subject['id']] ?? []
                )),
                'components' => $components[$subject['id']] ?? []
            ];
        }

        return $result;
    }

    /**
     * Declares which subjects this entry exam covers. A row may carry
     * max_marks as a shortcut for "no sub-marks": if the subject has no
     * components yet, a default "Total" component of that size is created.
     *
     * @param array<int,array<string,mixed>> $rows subject_id, subject_type?, include_in_total?, pass_marks?, max_marks?
     * @return array<int,array<string,mixed>>
     */
    public function saveSubjects(int $examId, int $branchId, array $rows): array
    {
        $exam = $this->requireEntry($examId, $branchId, true);

        $allowed = [];
        foreach ($this->ci->legacyexamrepository->classSubjects($branchId, (int) $exam['class_id']) as $subject) {
            $allowed[$subject['id']] = $subject['subject_type'];
        }

        $seen = [];
        foreach ($rows as $index => $row) {
            $subjectId = (int) ($row['subject_id'] ?? 0);

            if (!isset($allowed[$subjectId])) {
                throw new InvalidArgumentException(sprintf('Subject %d is not assigned to this exam\'s class.', $subjectId));
            }
            if (isset($seen[$subjectId])) {
                throw new InvalidArgumentException(sprintf('Subject %d was supplied more than once.', $subjectId));
            }
            $seen[$subjectId] = true;

            if (isset($row['subject_type']) && $row['subject_type'] !== '') {
                if (ExamSubjectType::normalize($row['subject_type']) === null) {
                    throw new InvalidArgumentException('subject_type must be one of ' . ExamSubjectType::allowedList() . '.');
                }
            }
            $rows[$index]['subject_type'] = ExamSubjectType::orDefault(
                ($row['subject_type'] ?? '') !== '' ? $row['subject_type'] : $allowed[$subjectId]
            );
            if (!ExamSubjectType::countsInTotal($rows[$index]['subject_type'])) {
                $rows[$index]['include_in_total'] = false;
            }
            if (isset($row['pass_marks']) && $row['pass_marks'] !== '' && (!is_numeric($row['pass_marks']) || $row['pass_marks'] < 0)) {
                throw new InvalidArgumentException('pass_marks must be a number greater than or equal to 0.');
            }
            if (isset($row['max_marks']) && $row['max_marks'] !== '' && (!is_numeric($row['max_marks']) || $row['max_marks'] <= 0)) {
                throw new InvalidArgumentException('max_marks must be a number greater than 0.');
            }
        }

        $existingComponents = [];
        foreach ($this->ci->ExamMgmtStructureModel->componentsForExam($examId) as $component) {
            $existingComponents[(int) $component['subject_id']][] = (int) $component['id'];
        }

        foreach ($this->ci->ExamMgmtStructureModel->subjectsForExam($examId) as $existing) {
            $subjectId = (int) $existing['subject_id'];
            if (!isset($seen[$subjectId]) && $this->ci->ExamMgmtMarksModel->anyForComponents($existingComponents[$subjectId] ?? [])) {
                throw new InvalidArgumentException(sprintf('Subject %d already has marks entered and cannot be removed from this exam.', $subjectId));
            }
        }

        $this->ci->ExamMgmtStructureModel->syncSubjects($examId, $rows);

        foreach ($rows as $row) {
            $subjectId = (int) $row['subject_id'];
            if (!isset($existingComponents[$subjectId]) && isset($row['max_marks']) && $row['max_marks'] !== '') {
                $this->ci->ExamMgmtStructureModel->syncComponents($examId, $subjectId, [[
                    'name' => self::DEFAULT_COMPONENT_NAME,
                    'max_marks' => (float) $row['max_marks'],
                    'is_default' => true
                ]]);
            }
        }

        $this->ci->examtreeservice->demoteIfReady($examId, $branchId);

        return $this->subjects($examId, $branchId);
    }

    /**
     * Replaces one subject's components. Rows with an "id" update that
     * component in place (keeping its marks); rows without one are new;
     * omitted existing components are deleted - refused if they have marks.
     *
     * @param array<int,array<string,mixed>> $rows id?, name, max_marks, pass_marks?, include_in_total?, is_bonus?, sort_order?
     * @return array<int,array<string,mixed>>
     */
    public function saveComponents(int $examId, int $branchId, int $subjectId, array $rows): array
    {
        $this->requireEntry($examId, $branchId, true);

        $subjectIds = array_map(
            static fn (array $row): int => (int) $row['subject_id'],
            $this->ci->ExamMgmtStructureModel->subjectsForExam($examId)
        );
        if (!in_array($subjectId, $subjectIds, true)) {
            throw new InvalidArgumentException(sprintf('Subject %d is not part of this exam - save the exam\'s subjects first.', $subjectId));
        }

        if ($rows === []) {
            throw new InvalidArgumentException('A subject needs at least one component.');
        }

        $existing = [];
        foreach ($this->ci->ExamMgmtStructureModel->componentsForSubject($examId, $subjectId) as $component) {
            $existing[(int) $component['id']] = $component;
        }

        $names = [];
        $keptIds = [];
        $hasBonus = false;
        $hasCounted = false;
        foreach ($rows as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                throw new InvalidArgumentException('Every component needs a name.');
            }
            $key = mb_strtolower($name);
            if (isset($names[$key])) {
                throw new InvalidArgumentException(sprintf('Component name "%s" was supplied more than once for this subject.', $name));
            }
            $names[$key] = true;

            if (!isset($row['max_marks']) || !is_numeric($row['max_marks']) || (float) $row['max_marks'] <= 0) {
                throw new InvalidArgumentException(sprintf('Component "%s": max_marks must be a number greater than 0.', $name));
            }
            if (isset($row['pass_marks']) && $row['pass_marks'] !== '' && $row['pass_marks'] !== null) {
                if (!is_numeric($row['pass_marks']) || (float) $row['pass_marks'] < 0 || (float) $row['pass_marks'] > (float) $row['max_marks']) {
                    throw new InvalidArgumentException(sprintf('Component "%s": pass_marks must be between 0 and max_marks.', $name));
                }
            }

            if (!empty($row['is_bonus'])) {
                if (array_key_exists('include_in_total', $row) && !$row['include_in_total']) {
                    throw new InvalidArgumentException(sprintf('Component "%s": a bonus component must count in the total (include_in_total cannot be false).', $name));
                }
                $hasBonus = true;
            } elseif (($row['include_in_total'] ?? true)) {
                $hasCounted = true;
            }

            if (isset($row['id'])) {
                if (!isset($existing[(int) $row['id']])) {
                    throw new InvalidArgumentException(sprintf('Component %d does not belong to this exam and subject.', (int) $row['id']));
                }
                $keptIds[(int) $row['id']] = true;
            }
        }

        if ($hasBonus && !$hasCounted) {
            throw new InvalidArgumentException('A subject with a bonus component needs at least one ordinary component that counts in the total - the bonus is capped at their maximum.');
        }

        $removedWithMarks = array_diff(array_keys($existing), array_keys($keptIds));
        if ($this->ci->ExamMgmtMarksModel->anyForComponents(array_values($removedWithMarks))) {
            throw new InvalidArgumentException('A component that already has marks entered cannot be removed.');
        }

        $rows = array_map(static function (array $row): array {
            $row['is_default'] = false;

            return $row;
        }, $rows);

        $this->ci->ExamMgmtStructureModel->syncComponents($examId, $subjectId, $rows);
        $this->ci->examtreeservice->demoteIfReady($examId, $branchId);

        return array_map(
            fn (array $row): array => $this->presentComponent($row),
            $this->ci->ExamMgmtStructureModel->componentsForSubject($examId, $subjectId)
        );
    }

    /**
     * @return array<string,mixed> the entry exam row
     */
    private function requireEntry(int $examId, int $branchId, bool $forEdit = false): array
    {
        $exam = $forEdit
            ? $this->ci->examtreeservice->requireEditable($examId, $branchId)
            : $this->ci->examtreeservice->requireExam($examId, $branchId);

        if ($exam['node_type'] !== 'entry') {
            throw new InvalidArgumentException('Subjects and components are configured on entry exams only - a composite exam takes them from its children.');
        }

        return $exam;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function presentComponent(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'max_marks' => (float) $row['max_marks'],
            'pass_marks' => $row['pass_marks'] !== null ? (float) $row['pass_marks'] : null,
            'include_in_total' => (bool) $row['include_in_total'],
            'is_bonus' => (bool) ($row['is_bonus'] ?? false),
            'is_default' => (bool) $row['is_default'],
            'sort_order' => (int) $row['sort_order']
        ];
    }
}
