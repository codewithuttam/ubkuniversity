<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_grading_scales. scale_type keeps scholastic
 * and co-scholastic scales permanently distinct - see
 * exammgmt_module.sql's header note.
 */
class GradingScaleModel extends CI_Model
{
    private const SELECT_COLUMNS = 'id, fk_branch_id, name, scale_type, created_at';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function create(int $branchId, string $name, string $scaleType): int
    {
        $this->db->insert('exammgmt_grading_scales', [
            'fk_branch_id' => $branchId,
            'name' => $name,
            'scale_type' => $scaleType
        ]);

        return (int) $this->db->insert_id();
    }

    public function delete(int $scaleId, int $branchId): bool
    {
        $this->db->where('id', $scaleId)->where('fk_branch_id', $branchId)->delete('exammgmt_grading_scales');

        return $this->db->affected_rows() > 0;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $scaleId, int $branchId): ?array
    {
        $row = $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_grading_scales')
            ->where('id', $scaleId)
            ->where('fk_branch_id', $branchId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * Unscoped lookup by id, for internal engine use (grade lookups
     * against a scale_id already validated as belonging to the branch
     * via the exam/area configuration that referenced it).
     *
     * @return array<string,mixed>|null
     */
    public function findById(int $scaleId): ?array
    {
        $row = $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_grading_scales')
            ->where('id', $scaleId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listForBranch(int $branchId, ?string $scaleType = null): array
    {
        $this->db->where('fk_branch_id', $branchId);
        if ($scaleType !== null) {
            $this->db->where('scale_type', $scaleType);
        }

        return $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_grading_scales')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }
}
