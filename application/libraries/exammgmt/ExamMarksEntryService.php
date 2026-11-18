<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Marks entry for one entry exam + subject. Validation is all-or-nothing:
 * every row is checked before anything is written, and the writes run in
 * one transaction, so a bad row never leaves a half-saved class.
 *
 * Marks stay editable until the exam is locked (a published exam may still
 * need a late correction); structure edits stop at published - see
 * ExamTreeService::requireEditable().
 */
class ExamMarksEntryService
{
    public const STATUSES = ['present', 'absent', 'exempt'];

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
     * The entry grid for one exam + subject: the active roster, the
     * components (columns) and every mark already saved.
     *
     * @return array{exam:array<string,mixed>,subject_id:int,components:array<int,array<string,mixed>>,students:array<int,array<string,mixed>>}
     */
    public function entryStructure(int $examId, int $branchId, int $subjectId, int $sectionId = 0): array
    {
        $exam = $this->requireEntryExam($examId, $branchId);
        $components = $this->componentsFor($examId, $subjectId);

        $roster = $this->ci->legacyexamrepository->classSectionRoster($branchId, (int) $exam['class_id'], $sectionId, (int) $exam['session_id']);
        $studentIds = array_map(static fn (array $student): int => (int) $student['id'], $roster);
        $marks = $this->ci->ExamMgmtMarksModel->forComponents(array_column($components, 'id'), $studentIds);

        $students = array_map(static function (array $student) use ($components, $marks): array {
            $entered = [];
            foreach ($components as $component) {
                $mark = $marks[$student['id']][$component['id']] ?? null;
                $entered[] = [
                    'component_id' => $component['id'],
                    'value' => $mark['value'] ?? null,
                    'status' => $mark['status'] ?? 'present',
                    'entered' => $mark !== null
                ];
            }

            return $student + ['marks' => $entered];
        }, $roster);

        return [
            'exam' => ['id' => (int) $exam['id'], 'name' => $exam['name'], 'code' => $exam['code'], 'status' => $exam['status']],
            'subject_id' => $subjectId,
            'components' => $components,
            'students' => $students
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $rows each {student_id, marks: [{component_id, value?, status?}]}
     * @return array{saved_students:int,saved_marks:int}
     */
    public function bulkSave(int $examId, int $branchId, int $subjectId, string $enteredBy, array $rows, int $sectionId = 0): array
    {
        $exam = $this->requireEntryExam($examId, $branchId);

        if ($exam['status'] === 'locked') {
            throw new InvalidArgumentException(sprintf('Exam "%s" is locked - marks can no longer be changed.', $exam['name']));
        }

        $components = [];
        foreach ($this->componentsFor($examId, $subjectId) as $component) {
            $components[$component['id']] = $component;
        }

        if ($rows === []) {
            throw new InvalidArgumentException('No marks were supplied.');
        }

        $writes = [];
        $seenStudents = [];

        foreach ($rows as $row) {
            $studentId = (int) ($row['student_id'] ?? 0);

            if ($studentId <= 0 || isset($seenStudents[$studentId])) {
                throw new InvalidArgumentException(sprintf('student_id %d is missing or repeated.', $studentId));
            }
            $seenStudents[$studentId] = true;

            if (!$this->ci->legacyexamrepository->studentInClassSection($branchId, $studentId, (int) $exam['class_id'], $sectionId, (int) $exam['session_id'])) {
                throw new InvalidArgumentException(sprintf('Student %d is not an active student of this exam\'s class.', $studentId));
            }

            $seenComponents = [];
            foreach ((array) ($row['marks'] ?? []) as $mark) {
                $componentId = (int) ($mark['component_id'] ?? 0);

                if (!isset($components[$componentId])) {
                    throw new InvalidArgumentException(sprintf('Component %d does not belong to this exam and subject.', $componentId));
                }
                if (isset($seenComponents[$componentId])) {
                    throw new InvalidArgumentException(sprintf('Component %d was supplied twice for student %d.', $componentId, $studentId));
                }
                $seenComponents[$componentId] = true;

                $status = (string) ($mark['status'] ?? 'present');
                if (!in_array($status, self::STATUSES, true)) {
                    throw new InvalidArgumentException('status must be one of: ' . implode(', ', self::STATUSES) . '.');
                }

                $value = null;
                if ($status === 'present' && array_key_exists('value', $mark) && $mark['value'] !== null && $mark['value'] !== '') {
                    if (!is_numeric($mark['value']) || (float) $mark['value'] < 0) {
                        throw new InvalidArgumentException(sprintf('Student %d, "%s": marks must be a number of 0 or more.', $studentId, $components[$componentId]['name']));
                    }
                    if ((float) $mark['value'] > $components[$componentId]['max_marks']) {
                        throw new InvalidArgumentException(sprintf(
                            'Student %d, "%s": %s exceeds the maximum of %s.',
                            $studentId,
                            $components[$componentId]['name'],
                            $mark['value'],
                            $components[$componentId]['max_marks']
                        ));
                    }
                    $value = (float) $mark['value'];
                }

                $writes[] = [$componentId, $studentId, $value, $status];
            }
        }

        $db = $this->ci->db;
        $db->trans_start();
        foreach ($writes as [$componentId, $studentId, $value, $status]) {
            $this->ci->ExamMgmtMarksModel->upsert($componentId, $studentId, $value, $status, $enteredBy);
        }
        $db->trans_complete();

        if ($db->trans_status() === false) {
            throw new RuntimeException('Marks could not be saved.');
        }

        return ['saved_students' => count($seenStudents), 'saved_marks' => count($writes)];
    }

    /**
     * @return array<string,mixed>
     */
    private function requireEntryExam(int $examId, int $branchId): array
    {
        $exam = $this->ci->examtreeservice->requireExam($examId, $branchId);

        if ($exam['node_type'] !== 'entry') {
            throw new InvalidArgumentException('Marks are entered on entry exams only - a composite exam is calculated from its children.');
        }

        return $exam;
    }

    /**
     * @return array<int,array{id:int,name:string,max_marks:float,pass_marks:?float,include_in_total:bool,is_bonus:bool}>
     */
    private function componentsFor(int $examId, int $subjectId): array
    {
        $components = $this->ci->ExamMgmtStructureModel->componentsForSubject($examId, $subjectId);

        if ($components === []) {
            throw new InvalidArgumentException(sprintf('Subject %d has no components configured for this exam.', $subjectId));
        }

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'max_marks' => (float) $row['max_marks'],
            'pass_marks' => $row['pass_marks'] !== null ? (float) $row['pass_marks'] : null,
            'include_in_total' => (bool) $row['include_in_total'],
            'is_bonus' => (bool) ($row['is_bonus'] ?? false)
        ], $components);
    }
}
