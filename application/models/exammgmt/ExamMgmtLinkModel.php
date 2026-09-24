<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_exam_links (composite -> child edges).
 * Self-link / cycle / same-class validation lives in ExamTreeService.
 */
class ExamMgmtLinkModel extends CI_Model
{
    private const COLUMNS = 'id, fk_parent_id, fk_child_id, scale_to, label, sort_order';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function add(int $parentId, int $childId, ?float $scaleTo, ?string $label, int $sortOrder): int
    {
        $this->db->insert('exammgmt_exam_links', [
            'fk_parent_id' => $parentId,
            'fk_child_id' => $childId,
            'scale_to' => $scaleTo,
            'label' => $label,
            'sort_order' => $sortOrder
        ]);

        return (int) $this->db->insert_id();
    }

    public function update(int $linkId, int $parentId, ?float $scaleTo, ?string $label, int $sortOrder): void
    {
        $this->db->where('id', $linkId)->where('fk_parent_id', $parentId)->update('exammgmt_exam_links', [
            'scale_to' => $scaleTo,
            'label' => $label,
            'sort_order' => $sortOrder
        ]);
    }

    public function remove(int $linkId, int $parentId): bool
    {
        $this->db->where('id', $linkId)->where('fk_parent_id', $parentId)->delete('exammgmt_exam_links');

        return $this->db->affected_rows() > 0;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $linkId, int $parentId): ?array
    {
        $row = $this->db
            ->select(self::COLUMNS)
            ->from('exammgmt_exam_links')
            ->where('id', $linkId)
            ->where('fk_parent_id', $parentId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    public function edgeExists(int $parentId, int $childId): bool
    {
        return $this->db
            ->from('exammgmt_exam_links')
            ->where('fk_parent_id', $parentId)
            ->where('fk_child_id', $childId)
            ->count_all_results() > 0;
    }

    /**
     * @return array<int,array<string,mixed>> ordered by sort_order, id
     */
    public function childrenOf(int $parentId): array
    {
        return $this->db
            ->select(self::COLUMNS)
            ->from('exammgmt_exam_links')
            ->where('fk_parent_id', $parentId)
            ->order_by('sort_order', 'ASC')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * @return array<int,int> ids of composites that include this node
     */
    public function parentIdsOf(int $childId): array
    {
        $rows = $this->db->select('fk_parent_id')->from('exammgmt_exam_links')->where('fk_child_id', $childId)->get()->result_array();

        return array_map(static fn (array $row): int => (int) $row['fk_parent_id'], $rows);
    }

    /**
     * Every edge whose parent is in $parentIds, ordered - one query for a
     * whole level of the tree.
     *
     * @param array<int,int> $parentIds
     * @return array<int,array<string,mixed>>
     */
    public function edgesForParents(array $parentIds): array
    {
        if ($parentIds === []) {
            return [];
        }

        return $this->db
            ->select(self::COLUMNS)
            ->from('exammgmt_exam_links')
            ->where_in('fk_parent_id', $parentIds)
            ->order_by('fk_parent_id', 'ASC')
            ->order_by('sort_order', 'ASC')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }

    public function nextSortOrder(int $parentId): int
    {
        $row = $this->db->select_max('sort_order', 'max_sort')->from('exammgmt_exam_links')->where('fk_parent_id', $parentId)->get()->row_array();

        return $row && $row['max_sort'] !== null ? (int) $row['max_sort'] + 1 : 0;
    }
}
