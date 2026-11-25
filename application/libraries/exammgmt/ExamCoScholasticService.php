<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Co-scholastic categories/areas, their marks, and per-student notes
 * (remark, manual attendance, promoted-to class). All of it is entered
 * against the exam node a report is generated for (a term / annual
 * composite or a single entry exam).
 */
class ExamCoScholasticService
{
    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->library('reportcard/LegacyExamRepository');
        $this->ci->load->library('exammgmt/ExamTreeService');
        $this->ci->load->model('exammgmt/ExamMgmtCoScholasticModel', 'ExamMgmtCoScholasticModel');
        $this->ci->load->model('exammgmt/ExamMgmtGradingModel', 'ExamMgmtGradingModel');
    }

    /**
     * @return array<string,mixed>
     */
    public function createCategory(int $branchId, string $name, int $sortOrder = 0): array
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('name is required.');
        }
        if ($this->ci->ExamMgmtCoScholasticModel->categoryNameExists($branchId, $name)) {
            throw new InvalidArgumentException(sprintf('Category "%s" already exists.', $name));
        }

        $id = $this->ci->ExamMgmtCoScholasticModel->createCategory($branchId, $name, $sortOrder);

        return $this->ci->ExamMgmtCoScholasticModel->findCategory($id, $branchId) ?? [];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listCategories(int $branchId): array
    {
        return $this->ci->ExamMgmtCoScholasticModel->listCategories($branchId);
    }

    public function deleteCategory(int $categoryId, int $branchId): void
    {
        if (!$this->ci->ExamMgmtCoScholasticModel->deleteCategory($categoryId, $branchId)) {
            throw new InvalidArgumentException(sprintf('Category %d not found.', $categoryId));
        }
    }

    /**
     * @param array<string,mixed> $params class_id, name, fk_scale_id, category_id?, sort_order?
     * @return array<string,mixed>
     */
    public function createArea(int $branchId, array $params): array
    {
        $classId = (int) ($params['class_id'] ?? 0);
        if (!$this->ci->legacyexamrepository->classBelongsToBranch($branchId, $classId)) {
            throw new InvalidArgumentException(sprintf('Class %d does not belong to this branch.', $classId));
        }

        $name = trim((string) ($params['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('name is required.');
        }
        if ($this->ci->ExamMgmtCoScholasticModel->areaNameExists($branchId, $classId, $name)) {
            throw new InvalidArgumentException(sprintf('Area "%s" already exists for this class.', $name));
        }

        $scale = $this->ci->ExamMgmtGradingModel->findScale((int) ($params['fk_scale_id'] ?? 0), $branchId);
        if ($scale === null || $scale['scale_type'] !== 'co_scholastic') {
            throw new InvalidArgumentException('fk_scale_id must be a co-scholastic grading scale of this branch.');
        }

        $categoryId = isset($params['category_id']) && $params['category_id'] !== '' ? (int) $params['category_id'] : null;
        if ($categoryId !== null && $this->ci->ExamMgmtCoScholasticModel->findCategory($categoryId, $branchId) === null) {
            throw new InvalidArgumentException(sprintf('Category %d not found.', $categoryId));
        }

        $id = $this->ci->ExamMgmtCoScholasticModel->createArea($branchId, $classId, $categoryId, $name, (int) $scale['id'], (int) ($params['sort_order'] ?? 0));

        return $this->ci->ExamMgmtCoScholasticModel->findArea($id, $branchId) ?? [];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listAreas(int $branchId, int $classId): array
    {
        return $this->ci->ExamMgmtCoScholasticModel->areasForClass($branchId, $classId);
    }

    public function deleteArea(int $areaId, int $branchId): void
    {
        if (!$this->ci->ExamMgmtCoScholasticModel->deleteArea($areaId, $branchId)) {
            throw new InvalidArgumentException(sprintf('Area %d not found.', $areaId));
        }
    }

    /**
     * @return array{exam:array<string,mixed>,areas:array<int,array<string,mixed>>,students:array<int,array<string,mixed>>}
     */
    public function entryStructure(int $examId, int $branchId, int $sectionId = 0): array
    {
        $exam = $this->ci->examtreeservice->requireExam($examId, $branchId);
        $areas = $this->ci->ExamMgmtCoScholasticModel->areasForClass($branchId, (int) $exam['class_id']);

        $roster = $this->ci->legacyexamrepository->classSectionRoster($branchId, (int) $exam['class_id'], $sectionId, (int) $exam['session_id']);
        $studentIds = array_map(static fn (array $s): int => (int) $s['id'], $roster);
        $marks = $this->ci->ExamMgmtCoScholasticModel->marksForExam($examId, $studentIds);
        $notes = $this->ci->ExamMgmtCoScholasticModel->notesForExam($examId, $studentIds);

        $students = array_map(static function (array $student) use ($areas, $marks, $notes): array {
            $entered = [];
            foreach ($areas as $area) {
                $mark = $marks[$student['id']][(int) $area['id']] ?? null;
                $entered[] = [
                    'area_id' => (int) $area['id'],
                    'value' => $mark['value'] ?? null,
                    'grade_label' => $mark['grade_label'] ?? null
                ];
            }

            $note = $notes[$student['id']] ?? [];

            return $student + [
                'marks' => $entered,
                'remarks' => $note['remarks'] ?? null,
                'days_present' => $note['days_present'] ?? null,
                'working_days' => $note['working_days'] ?? null,
                'promoted_to' => $note['promoted_to'] ?? null
            ];
        }, $roster);

        return [
            'exam' => [
                'id' => (int) $exam['id'],
                'name' => $exam['name'],
                'code' => $exam['code'],
                'status' => $exam['status'],
                'attendance_mode' => (string) ($exam['attendance_mode'] ?? 'none'),
                // Working days for the whole class (report settings); a
                // student's own working_days, when entered, wins over it.
                'report_working_days' => isset($exam['report_working_days']) ? (float) $exam['report_working_days'] : null
            ],
            'areas' => $areas,
            'students' => $students
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $rows each {student_id, marks:[{area_id, value?, grade_label?}],
     *                                          remarks?, days_present?, working_days?, promoted_to?} - a note
     *                                          key that is left out is left unchanged
     * @return array{saved_students:int,saved_marks:int}
     */
    public function bulkSave(int $examId, int $branchId, array $rows, int $sectionId = 0): array
    {
        $exam = $this->ci->examtreeservice->requireExam($examId, $branchId);

        if ($exam['status'] === 'locked') {
            throw new InvalidArgumentException(sprintf('Exam "%s" is locked - co-scholastic marks can no longer be changed.', $exam['name']));
        }

        $areas = [];
        foreach ($this->ci->ExamMgmtCoScholasticModel->areasForClass($branchId, (int) $exam['class_id']) as $area) {
            $areas[(int) $area['id']] = $area;
        }

        $bandsByScale = $this->ci->ExamMgmtGradingModel->bandsForScales(array_unique(array_map(
            static fn (array $area): int => (int) $area['fk_scale_id'],
            $areas
        )));

        $writes = [];
        $noteWrites = [];

        foreach ($rows as $row) {
            $studentId = (int) ($row['student_id'] ?? 0);
            if (!$this->ci->legacyexamrepository->studentInClassSection($branchId, $studentId, (int) $exam['class_id'], $sectionId, (int) $exam['session_id'])) {
                throw new InvalidArgumentException(sprintf('Student %d is not an active student of this exam\'s class.', $studentId));
            }

            foreach ((array) ($row['marks'] ?? []) as $mark) {
                $areaId = (int) ($mark['area_id'] ?? 0);
                if (!isset($areas[$areaId])) {
                    throw new InvalidArgumentException(sprintf('Area %d does not belong to this exam\'s class.', $areaId));
                }

                $value = null;
                if (isset($mark['value']) && $mark['value'] !== '' && $mark['value'] !== null) {
                    if (!is_numeric($mark['value']) || (float) $mark['value'] < 0) {
                        throw new InvalidArgumentException(sprintf('Area %d: value must be a number of 0 or more.', $areaId));
                    }
                    $value = (float) $mark['value'];
                }

                $grade = isset($mark['grade_label']) && trim((string) $mark['grade_label']) !== '' ? trim((string) $mark['grade_label']) : null;
                if ($grade !== null) {
                    $labels = array_map(
                        static fn (array $band): string => (string) $band['grade_label'],
                        $bandsByScale[(int) $areas[$areaId]['fk_scale_id']] ?? []
                    );
                    if (!in_array($grade, $labels, true)) {
                        throw new InvalidArgumentException(sprintf('Area %d: grade "%s" is not in its grading scale.', $areaId, $grade));
                    }
                }

                $writes[] = [$areaId, $studentId, $value, $grade];
            }

            $note = $this->noteFields($studentId, $row, isset($exam['report_working_days']) ? (float) $exam['report_working_days'] : null);
            if ($note !== []) {
                $noteWrites[$studentId] = $note;
            }
        }

        $db = $this->ci->db;
        $db->trans_start();
        foreach ($writes as [$areaId, $studentId, $value, $grade]) {
            $this->ci->ExamMgmtCoScholasticModel->upsertMark($examId, $areaId, $studentId, $value, $grade);
        }
        foreach ($noteWrites as $studentId => $note) {
            $this->ci->ExamMgmtCoScholasticModel->upsertNote($examId, $studentId, $note);
        }
        $db->trans_complete();

        if ($db->trans_status() === false) {
            throw new RuntimeException('Co-scholastic marks could not be saved.');
        }

        return ['saved_students' => count(array_unique(array_column($rows, 'student_id'))), 'saved_marks' => count($writes)];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed> only the note keys the row actually sent
     */
    private function noteFields(int $studentId, array $row, ?float $examWorkingDays = null): array
    {
        $note = [];

        if (array_key_exists('remarks', $row)) {
            $note['remarks'] = $row['remarks'] === null ? null : trim((string) $row['remarks']);
        }

        foreach (['days_present', 'working_days'] as $field) {
            if (!array_key_exists($field, $row)) {
                continue;
            }
            $value = $row[$field];
            if ($value === null || $value === '') {
                $note[$field] = null;
                continue;
            }
            if (!is_numeric($value) || (float) $value < 0 || (float) $value > 999) {
                throw new InvalidArgumentException(sprintf('Student %d: %s must be a number between 0 and 999.', $studentId, $field));
            }
            $note[$field] = round((float) $value, 1);
        }

        if (isset($note['days_present'], $note['working_days']) && $note['days_present'] > $note['working_days']) {
            throw new InvalidArgumentException(sprintf('Student %d: days_present cannot be more than working_days.', $studentId));
        }
        if (isset($note['days_present']) && !isset($note['working_days']) && $examWorkingDays !== null && $note['days_present'] > $examWorkingDays) {
            throw new InvalidArgumentException(sprintf('Student %d: days_present cannot be more than the exam\'s %s working days.', $studentId, (string) $examWorkingDays));
        }

        if (array_key_exists('promoted_to', $row)) {
            $promotedTo = $row['promoted_to'] === null ? '' : trim((string) $row['promoted_to']);
            if (mb_strlen($promotedTo) > 100) {
                throw new InvalidArgumentException(sprintf('Student %d: promoted_to cannot be longer than 100 characters.', $studentId));
            }
            $note['promoted_to'] = $promotedTo === '' ? null : $promotedTo;
        }

        return $note;
    }
}
