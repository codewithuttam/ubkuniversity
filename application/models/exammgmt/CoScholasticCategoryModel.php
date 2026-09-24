<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_co_scholastic_categories. Categories are
 * optional groupings for co-scholastic areas - see
 * CoScholasticAreaModel's nullable category_id.
 */
class CoScholasticCategoryModel extends CI_Model
{
    private const SELECT_COLUMNS = 'id, fk_branch_id, name, sort_order';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function create(int $branchId, string $name, int $sortOrder = 0): int
    {
        $this->db->insert('exammgmt_co_scholastic_categories', [
            'fk_branch_id' => $branchId,
            'name' => $name,
            'sort_order' => $sortOrder
        ]);

        return (int) $this->db->insert_id();
    }

    public function delete(int $categoryId, int $branchId): bool
    {
        $this->db->where('id', $categoryId)->where('fk_branch_id', $branchId)->delete('exammgmt_co_scholastic_categories');

        return $this->db->affected_rows() > 0;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listForBranch(int $branchId): array
    {
        return $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_co_scholastic_categories')
            ->where('fk_branch_id', $branchId)
            ->order_by('sort_order', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $categoryId, int $branchId): ?array
    {
        $row = $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_co_scholastic_categories')
            ->where('id', $categoryId)
            ->where('fk_branch_id', $branchId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }
}
