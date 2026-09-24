<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_grading_bands. GradeResolver is the only
 * consumer of listForScale() for actual grade lookups - this model
 * has no lookup-by-value method of its own, to keep the "which band
 * matches this value" rule in one place.
 */
class GradingBandModel extends CI_Model
{
    private const SELECT_COLUMNS = 'id, fk_scale_id, grade_label, min_value, max_value, remark, sort_order';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * Replaces every band row for this scale with the given set - same
     * replace-all pattern as the exam-subject models.
     *
     * @param array<int,array{grade_label:string,min_value:float,max_value:float,remark?:string,sort_order?:int}> $rows
     */
    public function replaceForScale(int $scaleId, array $rows): void
    {
        $this->db->delete('exammgmt_grading_bands', ['fk_scale_id' => $scaleId]);

        foreach ($rows as $index => $row) {
            $this->db->insert('exammgmt_grading_bands', [
                'fk_scale_id' => $scaleId,
                'grade_label' => (string) $row['grade_label'],
                'min_value' => (float) $row['min_value'],
                'max_value' => (float) $row['max_value'],
                'remark' => $row['remark'] ?? null,
                'sort_order' => (int) ($row['sort_order'] ?? $index)
            ]);
        }
    }

    /**
     * @return array<int,array<string,mixed>> ordered by sort_order
     */
    public function listForScale(int $scaleId): array
    {
        return $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_grading_bands')
            ->where('fk_scale_id', $scaleId)
            ->order_by('sort_order', 'ASC')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }
}
