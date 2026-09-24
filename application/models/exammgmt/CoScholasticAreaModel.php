<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_co_scholastic_areas. category_id nullable -
 * Type A schools may leave areas flat. fk_scale_id must reference a
 * scale_type='co_scholastic' row - enforced by CoScholasticService
 * before create()/update() are called, not by the database.
 */
class CoScholasticAreaModel extends CI_Model
{
    private const SELECT_COLUMNS = 'id, fk_branch_id, class_id, category_id, name, fk_scale_id, sort_order';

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
        $this->db->insert('exammgmt_co_scholastic_areas', [
            'fk_branch_id' => (int) $data['fk_branch_id'],
            'class_id' => (int) $data['class_id'],
            'category_id' => isset($data['category_id']) ? (int) $data['category_id'] : null,
            'name' => (string) $data['name'],
            'fk_scale_id' => (int) $data['fk_scale_id'],
            'sort_order' => (int) ($data['sort_order'] ?? 0)
        ]);

        return (int) $this->db->insert_id();
    }

    public function delete(int $areaId, int $branchId): bool
    {
        $this->db->where('id', $areaId)->where('fk_branch_id', $branchId)->delete('exammgmt_co_scholastic_areas');

        return $this->db->affected_rows() > 0;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listForClass(int $branchId, int $classId): array
    {
        return $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_co_scholastic_areas')
            ->where('fk_branch_id', $branchId)
            ->where('class_id', $classId)
            ->order_by('category_id', 'ASC')
            ->order_by('sort_order', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $areaId, int $branchId): ?array
    {
        $row = $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_co_scholastic_areas')
            ->where('id', $areaId)
            ->where('fk_branch_id', $branchId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }
}
