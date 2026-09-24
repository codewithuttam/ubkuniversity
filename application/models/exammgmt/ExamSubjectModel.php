<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_exam_subjects - the single source of truth
 * for an exam's subject list + max marks (see exammgmt_module.sql).
 * Groups and parent exams never store their own subject list; they
 * always resolve it from their members/children through this model.
 */
class ExamSubjectModel extends CI_Model
{
    private const SELECT_COLUMNS = 'id, fk_exam_id, subject_id, subject_type, max_marks, sort_order';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * Replaces every subject row for this exam with the given set -
     * same pattern as ReportCardExamGroupMappingModel::replaceForExam(),
     * simpler and safer than diffing individual rows for a config list
     * this small.
     *
     * @param array<int,array{subject_id:int,subject_type:string,max_marks:float,sort_order?:int}> $rows
     */
    public function replaceForExam(int $examId, array $rows): void
    {
        $this->db->delete('exammgmt_exam_subjects', ['fk_exam_id' => $examId]);

        foreach ($rows as $index => $row) {
            $this->db->insert('exammgmt_exam_subjects', [
                'fk_exam_id' => $examId,
                'subject_id' => (int) $row['subject_id'],
                'subject_type' => (string) ($row['subject_type'] ?? 'major'),
                'max_marks' => (float) $row['max_marks'],
                'sort_order' => (int) ($row['sort_order'] ?? $index)
            ]);
        }
    }

    /**
     * @return array<int,array<string,mixed>> ordered by sort_order
     */
    public function listForExam(int $examId): array
    {
        return $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_exam_subjects')
            ->where('fk_exam_id', $examId)
            ->order_by('sort_order', 'ASC')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findForExamSubject(int $examId, int $subjectId): ?array
    {
        $row = $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_exam_subjects')
            ->where('fk_exam_id', $examId)
            ->where('subject_id', $subjectId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * @return array<int,int>
     */
    public function subjectIdsForExam(int $examId): array
    {
        $rows = $this->db
            ->select('subject_id')
            ->from('exammgmt_exam_subjects')
            ->where('fk_exam_id', $examId)
            ->order_by('sort_order', 'ASC')
            ->get()
            ->result_array();

        return array_map(static fn (array $row): int => (int) $row['subject_id'], $rows);
    }
}
