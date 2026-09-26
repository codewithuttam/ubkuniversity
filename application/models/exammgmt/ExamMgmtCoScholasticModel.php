<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_co_scholastic_categories / _areas / _marks
 * and exammgmt_remarks (per-student remarks share the same "entered
 * against the exam node a report is generated for" ownership).
 */
class ExamMgmtCoScholasticModel extends CI_Model
{
    public const NOTE_FIELDS = ['remarks', 'days_present', 'working_days', 'promoted_to'];

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function createCategory(int $branchId, string $name, int $sortOrder): int
    {
        $this->db->insert('exammgmt_co_scholastic_categories', [
            'fk_branch_id' => $branchId,
            'name' => $name,
            'sort_order' => $sortOrder
        ]);

        return (int) $this->db->insert_id();
    }

    public function categoryNameExists(int $branchId, string $name): bool
    {
        return $this->db->from('exammgmt_co_scholastic_categories')->where('fk_branch_id', $branchId)->where('name', $name)->count_all_results() > 0;
    }

    public function deleteCategory(int $categoryId, int $branchId): bool
    {
        $this->db->where('id', $categoryId)->where('fk_branch_id', $branchId)->delete('exammgmt_co_scholastic_categories');

        return $this->db->affected_rows() > 0;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listCategories(int $branchId): array
    {
        return $this->db
            ->select('id, fk_branch_id, name, sort_order')
            ->from('exammgmt_co_scholastic_categories')
            ->where('fk_branch_id', $branchId)
            ->order_by('sort_order', 'ASC')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }

    public function findCategory(int $categoryId, int $branchId): ?array
    {
        $row = $this->db
            ->select('id, fk_branch_id, name, sort_order')
            ->from('exammgmt_co_scholastic_categories')
            ->where('id', $categoryId)
            ->where('fk_branch_id', $branchId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    public function createArea(int $branchId, int $classId, ?int $categoryId, string $name, int $scaleId, int $sortOrder): int
    {
        $this->db->insert('exammgmt_co_scholastic_areas', [
            'fk_branch_id' => $branchId,
            'class_id' => $classId,
            'category_id' => $categoryId,
            'name' => $name,
            'fk_scale_id' => $scaleId,
            'sort_order' => $sortOrder
        ]);

        return (int) $this->db->insert_id();
    }

    public function areaNameExists(int $branchId, int $classId, string $name): bool
    {
        return $this->db
            ->from('exammgmt_co_scholastic_areas')
            ->where('fk_branch_id', $branchId)
            ->where('class_id', $classId)
            ->where('name', $name)
            ->count_all_results() > 0;
    }

    public function deleteArea(int $areaId, int $branchId): bool
    {
        $this->db->where('id', $areaId)->where('fk_branch_id', $branchId)->delete('exammgmt_co_scholastic_areas');

        return $this->db->affected_rows() > 0;
    }

    public function findArea(int $areaId, int $branchId): ?array
    {
        $row = $this->db
            ->select('id, fk_branch_id, class_id, category_id, name, fk_scale_id, sort_order')
            ->from('exammgmt_co_scholastic_areas')
            ->where('id', $areaId)
            ->where('fk_branch_id', $branchId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * @return array<int,array<string,mixed>> ordered by category, sort_order, id
     */
    public function areasForClass(int $branchId, int $classId): array
    {
        return $this->db
            ->select('a.id, a.class_id, a.category_id, c.name AS category_name, a.name, a.fk_scale_id, a.sort_order')
            ->from('exammgmt_co_scholastic_areas a')
            ->join('exammgmt_co_scholastic_categories c', 'c.id = a.category_id', 'left')
            ->where('a.fk_branch_id', $branchId)
            ->where('a.class_id', $classId)
            ->order_by('c.sort_order', 'ASC')
            ->order_by('a.sort_order', 'ASC')
            ->order_by('a.id', 'ASC')
            ->get()
            ->result_array();
    }

    public function upsertMark(int $examId, int $areaId, int $studentId, ?float $marksValue, ?string $gradeLabel): void
    {
        $this->db->query(
            'INSERT INTO exammgmt_co_scholastic_marks (fk_exam_id, area_id, student_id, marks_value, grade_label) '
            . 'VALUES (?, ?, ?, ?, ?) '
            . 'ON DUPLICATE KEY UPDATE marks_value = VALUES(marks_value), grade_label = VALUES(grade_label)',
            [$examId, $areaId, $studentId, $marksValue, $gradeLabel]
        );
    }

    /**
     * @param array<int,int>|null $studentIds
     * @return array<int,array<int,array{value:?float,grade_label:?string}>> studentId => areaId => mark
     */
    public function marksForExam(int $examId, ?array $studentIds = null): array
    {
        return $this->marksForExams([$examId], $studentIds)[$examId] ?? [];
    }

    /**
     * One query for several exams - an annual report reads its own marks
     * and each term's alongside.
     *
     * @param array<int,int> $examIds
     * @param array<int,int>|null $studentIds
     * @return array<int,array<int,array<int,array{value:?float,grade_label:?string}>>> examId => studentId => areaId => mark
     */
    public function marksForExams(array $examIds, ?array $studentIds = null): array
    {
        if ($examIds === [] || ($studentIds !== null && $studentIds === [])) {
            return [];
        }

        $this->db
            ->select('fk_exam_id, area_id, student_id, marks_value, grade_label')
            ->from('exammgmt_co_scholastic_marks')
            ->where_in('fk_exam_id', $examIds);

        if ($studentIds !== null) {
            $this->db->where_in('student_id', $studentIds);
        }

        $marks = [];
        foreach ($this->db->get()->result_array() as $row) {
            $marks[(int) $row['fk_exam_id']][(int) $row['student_id']][(int) $row['area_id']] = [
                'value' => $row['marks_value'] !== null ? (float) $row['marks_value'] : null,
                'grade_label' => $row['grade_label'] !== null ? (string) $row['grade_label'] : null
            ];
        }

        return $marks;
    }

    /**
     * Writes only the keys present in $fields (any of NOTE_FIELDS), so
     * saving a remark does not wipe manually entered attendance and the
     * other way round.
     *
     * @param array<string,mixed> $fields
     */
    public function upsertNote(int $examId, int $studentId, array $fields): void
    {
        $fields = array_intersect_key($fields, array_flip(self::NOTE_FIELDS));
        if ($fields === []) {
            return;
        }

        $columns = array_keys($fields);
        $this->db->query(
            'INSERT INTO exammgmt_remarks (fk_exam_id, student_id, ' . implode(', ', $columns) . ') '
            . 'VALUES (?, ?' . str_repeat(', ?', count($columns)) . ') '
            . 'ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn (string $c): string => $c . ' = VALUES(' . $c . ')', $columns)),
            array_merge([$examId, $studentId], array_values($fields))
        );
    }

    public function findRemark(int $examId, int $studentId): ?string
    {
        $row = $this->db
            ->select('remarks')
            ->from('exammgmt_remarks')
            ->where('fk_exam_id', $examId)
            ->where('student_id', $studentId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ? ($row['remarks'] !== null ? (string) $row['remarks'] : null) : null;
    }

    /**
     * @param array<int,int> $studentIds
     * @return array<int,array{remarks:?string,days_present:?float,working_days:?float,promoted_to:?string}> studentId => note
     */
    public function notesForExam(int $examId, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $rows = $this->db
            ->select('student_id, remarks, days_present, working_days, promoted_to')
            ->from('exammgmt_remarks')
            ->where('fk_exam_id', $examId)
            ->where_in('student_id', $studentIds)
            ->get()
            ->result_array();

        $byStudent = [];
        foreach ($rows as $row) {
            $byStudent[(int) $row['student_id']] = [
                'remarks' => $row['remarks'] !== null ? (string) $row['remarks'] : null,
                'days_present' => $row['days_present'] !== null ? (float) $row['days_present'] : null,
                'working_days' => $row['working_days'] !== null ? (float) $row['working_days'] : null,
                'promoted_to' => $row['promoted_to'] !== null ? (string) $row['promoted_to'] : null
            ];
        }

        return $byStudent;
    }
}
