<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_exam_subjects and exammgmt_exam_components -
 * an entry exam's subject list and each subject's mark slots.
 *
 * Both are SYNC operations (insert new / update existing / delete
 * removed), never delete-then-reinsert: components are referenced by
 * exammgmt_marks with ON DELETE CASCADE, so recreating a row would
 * silently wipe every student's marks for it. The service refuses to
 * drop a subject or component that already has marks.
 */
class ExamMgmtStructureModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @return array<int,array<string,mixed>> ordered by sort_order, subject_id
     */
    public function subjectsForExam(int $examId): array
    {
        return $this->db
            ->select('id, fk_exam_id, subject_id, subject_type, include_in_total, pass_marks, sort_order')
            ->from('exammgmt_exam_subjects')
            ->where('fk_exam_id', $examId)
            ->order_by('sort_order', 'ASC')
            ->order_by('subject_id', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * @param array<int,array<string,mixed>> $rows subject_id, subject_type?, include_in_total?, pass_marks?, sort_order?
     * @return array<int,int> subject ids removed by this sync
     */
    public function syncSubjects(int $examId, array $rows): array
    {
        $existing = [];
        foreach ($this->subjectsForExam($examId) as $row) {
            $existing[(int) $row['subject_id']] = true;
        }

        $keep = [];
        foreach (array_values($rows) as $index => $row) {
            $subjectId = (int) $row['subject_id'];
            $keep[$subjectId] = true;
            $data = [
                'subject_type' => (string) ($row['subject_type'] ?? 'major'),
                'include_in_total' => ($row['include_in_total'] ?? true) ? 1 : 0,
                'pass_marks' => isset($row['pass_marks']) && $row['pass_marks'] !== '' ? (float) $row['pass_marks'] : null,
                'sort_order' => (int) ($row['sort_order'] ?? $index)
            ];

            if (isset($existing[$subjectId])) {
                $this->db->where('fk_exam_id', $examId)->where('subject_id', $subjectId)->update('exammgmt_exam_subjects', $data);
            } else {
                $this->db->insert('exammgmt_exam_subjects', $data + ['fk_exam_id' => $examId, 'subject_id' => $subjectId]);
            }
        }

        $removed = array_values(array_diff(array_keys($existing), array_keys($keep)));
        if ($removed !== []) {
            $this->db->where('fk_exam_id', $examId)->where_in('subject_id', $removed)->delete('exammgmt_exam_subjects');
        }

        return $removed;
    }

    /**
     * @return array<int,array<string,mixed>> ordered by subject_id, sort_order, id
     */
    public function componentsForExam(int $examId): array
    {
        return $this->db
            ->select('id, fk_exam_id, subject_id, name, max_marks, pass_marks, include_in_total, is_bonus, is_default, sort_order')
            ->from('exammgmt_exam_components')
            ->where('fk_exam_id', $examId)
            ->order_by('subject_id', 'ASC')
            ->order_by('sort_order', 'ASC')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function componentsForSubject(int $examId, int $subjectId): array
    {
        return array_values(array_filter(
            $this->componentsForExam($examId),
            static fn (array $row): bool => (int) $row['subject_id'] === $subjectId
        ));
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findComponent(int $componentId): ?array
    {
        $row = $this->db
            ->select('id, fk_exam_id, subject_id, name, max_marks, pass_marks, include_in_total, is_bonus, is_default, sort_order')
            ->from('exammgmt_exam_components')
            ->where('id', $componentId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * @param array<int,array<string,mixed>> $rows id?, name, max_marks, pass_marks?, include_in_total?, is_bonus?, is_default?, sort_order?
     * @return array<int,int> ids of components removed by this sync
     */
    public function syncComponents(int $examId, int $subjectId, array $rows): array
    {
        $existing = [];
        foreach ($this->componentsForSubject($examId, $subjectId) as $row) {
            $existing[(int) $row['id']] = true;
        }

        $keep = [];
        foreach (array_values($rows) as $index => $row) {
            $data = [
                'name' => (string) $row['name'],
                'max_marks' => (float) $row['max_marks'],
                'pass_marks' => isset($row['pass_marks']) && $row['pass_marks'] !== '' ? (float) $row['pass_marks'] : null,
                'include_in_total' => ($row['include_in_total'] ?? true) ? 1 : 0,
                'is_bonus' => !empty($row['is_bonus']) ? 1 : 0,
                'is_default' => !empty($row['is_default']) ? 1 : 0,
                'sort_order' => (int) ($row['sort_order'] ?? $index)
            ];

            $id = isset($row['id']) ? (int) $row['id'] : 0;

            if ($id > 0 && isset($existing[$id])) {
                $keep[$id] = true;
                $this->db->where('id', $id)->update('exammgmt_exam_components', $data);
                continue;
            }

            $this->db->insert('exammgmt_exam_components', $data + ['fk_exam_id' => $examId, 'subject_id' => $subjectId]);
            $keep[(int) $this->db->insert_id()] = true;
        }

        $removed = array_values(array_diff(array_keys($existing), array_keys($keep)));
        if ($removed !== []) {
            $this->db->where_in('id', $removed)->delete('exammgmt_exam_components');
        }

        return $removed;
    }
}
