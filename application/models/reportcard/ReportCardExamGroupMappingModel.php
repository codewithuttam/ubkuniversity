<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over report_card_exam_group_mapping. Every method is scoped
 * by fk_report_card_exam_id (or fk_source_exam_id for the reverse
 * lookup), never by branch directly - the caller (service layer) is
 * responsible for having already confirmed ownership.
 */
class ReportCardExamGroupMappingModel extends CI_Model
{
    private const SELECT_COLUMNS = 'id, fk_report_card_exam_id, group_id, fk_source_exam_id, '
        . 'full_marks, weightage, sort_order, created_at, updated_at';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * Replaces every mapping row for this exam with the given set -
     * simpler and safer than diffing individual rows for a config table
     * this small, same pattern as ReportCardExamSubjectModel::replaceSubjectComponents().
     *
     * @param array<int,array{group_id:string,source_exam_id:int,full_marks:float,weightage:float,sort_order?:int}> $rows
     */
    public function replaceForExam(int $examId, array $rows): void
    {
        $this->db->delete('report_card_exam_group_mapping', ['fk_report_card_exam_id' => $examId]);

        foreach ($rows as $row) {
            $this->db->insert('report_card_exam_group_mapping', [
                'fk_report_card_exam_id' => $examId,
                'group_id' => (string) $row['group_id'],
                'fk_source_exam_id' => (int) $row['source_exam_id'],
                'full_marks' => (float) $row['full_marks'],
                'weightage' => (float) $row['weightage'],
                'sort_order' => (int) ($row['sort_order'] ?? 0)
            ]);
        }
    }

    /**
     * @return array<int,array<string,mixed>> every mapping row for this exam, ordered for stable rendering.
     */
    public function listForExam(int $examId): array
    {
        return $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('report_card_exam_group_mapping')
            ->where('fk_report_card_exam_id', $examId)
            ->order_by('group_id', 'ASC')
            ->order_by('sort_order', 'ASC')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * @return array<int,array<string,mixed>> this exam's mapping rows for one group only, in render order.
     */
    public function listForExamGroup(int $examId, string $groupId): array
    {
        return $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('report_card_exam_group_mapping')
            ->where('fk_report_card_exam_id', $examId)
            ->where('group_id', $groupId)
            ->order_by('sort_order', 'ASC')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * @return array<int,string> distinct group_ids this exam has at least one mapping row for.
     */
    public function groupIdsForExam(int $examId): array
    {
        $rows = $this->db
            ->select('group_id')
            ->distinct()
            ->from('report_card_exam_group_mapping')
            ->where('fk_report_card_exam_id', $examId)
            ->get()
            ->result_array();

        return array_map(static fn (array $row): string => (string) $row['group_id'], $rows);
    }

    /**
     * True when this exam is used as a SOURCE in some other exam's group
     * mapping - the guard against deleting an exam other report cards
     * still depend on.
     */
    public function isUsedAsSource(int $examId): bool
    {
        return $this->db
            ->from('report_card_exam_group_mapping')
            ->where('fk_source_exam_id', $examId)
            ->get()
            ->num_rows() > 0;
    }
}
