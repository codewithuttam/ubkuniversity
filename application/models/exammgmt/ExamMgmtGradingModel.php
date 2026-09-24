<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_grading_scales and exammgmt_grading_bands.
 * Grade lookup itself is ExamGradeResolver's job - this class has no
 * "which band matches" logic, to keep that rule in one place.
 */
class ExamMgmtGradingModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function createScale(int $branchId, string $name, string $scaleType): int
    {
        $this->db->insert('exammgmt_grading_scales', [
            'fk_branch_id' => $branchId,
            'name' => $name,
            'scale_type' => $scaleType
        ]);

        return (int) $this->db->insert_id();
    }

    public function scaleNameExists(int $branchId, string $scaleType, string $name): bool
    {
        return $this->db
            ->from('exammgmt_grading_scales')
            ->where('fk_branch_id', $branchId)
            ->where('scale_type', $scaleType)
            ->where('name', $name)
            ->count_all_results() > 0;
    }

    public function deleteScale(int $scaleId, int $branchId): bool
    {
        $this->db->where('id', $scaleId)->where('fk_branch_id', $branchId)->delete('exammgmt_grading_scales');

        return $this->db->affected_rows() > 0;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findScale(int $scaleId, int $branchId): ?array
    {
        $row = $this->db
            ->select('id, fk_branch_id, name, scale_type, created_at')
            ->from('exammgmt_grading_scales')
            ->where('id', $scaleId)
            ->where('fk_branch_id', $branchId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listScales(int $branchId, ?string $scaleType = null): array
    {
        $this->db->where('fk_branch_id', $branchId);
        if ($scaleType !== null) {
            $this->db->where('scale_type', $scaleType);
        }

        return $this->db
            ->select('id, fk_branch_id, name, scale_type, created_at')
            ->from('exammgmt_grading_scales')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * Replace-all is safe here: nothing references a band row by id (marks
     * store no grade - grades are always derived from the current bands).
     *
     * @param array<int,array{grade_label:string,min_value:float,max_value:float,remark?:?string}> $rows
     */
    public function replaceBands(int $scaleId, array $rows): void
    {
        $this->db->delete('exammgmt_grading_bands', ['fk_scale_id' => $scaleId]);

        foreach (array_values($rows) as $index => $row) {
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
     * @return array<int,array<string,mixed>> ordered by sort_order, id
     */
    public function bandsForScale(int $scaleId): array
    {
        return $this->db
            ->select('id, fk_scale_id, grade_label, min_value, max_value, remark, sort_order')
            ->from('exammgmt_grading_bands')
            ->where('fk_scale_id', $scaleId)
            ->order_by('sort_order', 'ASC')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * @param array<int,int> $scaleIds
     * @return array<int,array<int,array<string,mixed>>> scaleId => bands
     */
    public function bandsForScales(array $scaleIds): array
    {
        if ($scaleIds === []) {
            return [];
        }

        $rows = $this->db
            ->select('fk_scale_id, grade_label, min_value, max_value, remark, sort_order')
            ->from('exammgmt_grading_bands')
            ->where_in('fk_scale_id', $scaleIds)
            ->order_by('sort_order', 'ASC')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();

        $byScale = [];
        foreach ($rows as $row) {
            $byScale[(int) $row['fk_scale_id']][] = $row;
        }

        return $byScale;
    }
}
