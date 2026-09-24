<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_exam_subject_components. Serves Type A's
 * optional UT sub-columns, Type B's Main exam written components, and
 * Type B's Assessment exam per-subject skill components - the same
 * table, no per-case branching, since component sets are always
 * scoped to one exam+subject regardless of which pattern is using it.
 */
class ExamSubjectComponentModel extends CI_Model
{
    private const SELECT_COLUMNS = 'id, fk_exam_id, subject_id, name, max_marks, include_in_total, sort_order';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * Replaces every component row for this exam+subject with the
     * given set - same replace-all pattern as ExamSubjectModel.
     *
     * @param array<int,array{name:string,max_marks:float,include_in_total?:bool,sort_order?:int}> $rows
     */
    public function replaceForExamSubject(int $examId, int $subjectId, array $rows): void
    {
        $this->db->delete('exammgmt_exam_subject_components', [
            'fk_exam_id' => $examId,
            'subject_id' => $subjectId
        ]);

        foreach ($rows as $index => $row) {
            $this->db->insert('exammgmt_exam_subject_components', [
                'fk_exam_id' => $examId,
                'subject_id' => $subjectId,
                'name' => (string) $row['name'],
                'max_marks' => (float) $row['max_marks'],
                'include_in_total' => ($row['include_in_total'] ?? true) ? 1 : 0,
                'sort_order' => (int) ($row['sort_order'] ?? $index)
            ]);
        }
    }

    /**
     * @return array<int,array<string,mixed>> ordered by sort_order
     */
    public function listForExamSubject(int $examId, int $subjectId): array
    {
        return $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_exam_subject_components')
            ->where('fk_exam_id', $examId)
            ->where('subject_id', $subjectId)
            ->order_by('sort_order', 'ASC')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * @return array<int,array<string,mixed>> every component for the exam, across all subjects
     */
    public function listForExam(int $examId): array
    {
        return $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_exam_subject_components')
            ->where('fk_exam_id', $examId)
            ->order_by('subject_id', 'ASC')
            ->order_by('sort_order', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $componentId): ?array
    {
        $row = $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_exam_subject_components')
            ->where('id', $componentId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }
}
