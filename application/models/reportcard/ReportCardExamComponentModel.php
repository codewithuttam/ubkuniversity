<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over report_card_exam_components. Every method is scoped by
 * fk_report_card_exam_id, never by branch directly - the caller (service
 * layer) is responsible for having already confirmed the exam belongs
 * to the caller's branch.
 */
class ReportCardExamComponentModel extends CI_Model
{
    private const SELECT_COLUMNS = 'id, fk_report_card_exam_id, name, code, raw_field, full_marks, '
        . 'weightage, pass_marks, sort_order, status, created_at, updated_at';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function create(array $data): int
    {
        $this->db->insert('report_card_exam_components', $data);

        return (int) $this->db->insert_id();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function update(int $id, int $examId, array $data): bool
    {
        $this->db->update('report_card_exam_components', $data, ['id' => $id, 'fk_report_card_exam_id' => $examId]);

        return $this->db->affected_rows() > 0;
    }

    public function delete(int $id, int $examId): bool
    {
        $this->db->delete('report_card_exam_components', ['id' => $id, 'fk_report_card_exam_id' => $examId]);

        return $this->db->affected_rows() > 0;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id, int $examId): ?array
    {
        $row = $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('report_card_exam_components')
            ->where('id', $id)
            ->where('fk_report_card_exam_id', $examId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row !== null ? $row : null;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listForExam(int $examId): array
    {
        return $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('report_card_exam_components')
            ->where('fk_report_card_exam_id', $examId)
            ->order_by('sort_order', 'ASC')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }

    public function codeExists(int $examId, string $code, ?int $excludeId = null): bool
    {
        $this->db
            ->from('report_card_exam_components')
            ->where('fk_report_card_exam_id', $examId)
            ->where('code', $code);

        if ($excludeId !== null) {
            $this->db->where('id !=', $excludeId);
        }

        return $this->db->get()->num_rows() > 0;
    }

    public function rawFieldExists(int $examId, string $rawField, ?int $excludeId = null): bool
    {
        $this->db
            ->from('report_card_exam_components')
            ->where('fk_report_card_exam_id', $examId)
            ->where('raw_field', $rawField);

        if ($excludeId !== null) {
            $this->db->where('id !=', $excludeId);
        }

        return $this->db->get()->num_rows() > 0;
    }

    public function countForExam(int $examId): int
    {
        return $this->db->from('report_card_exam_components')->where('fk_report_card_exam_id', $examId)->count_all_results();
    }
}
