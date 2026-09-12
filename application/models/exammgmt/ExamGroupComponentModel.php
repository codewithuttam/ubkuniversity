<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_exam_group_components - a group's members
 * (each either an exam or another group; member_type/member_id is
 * polymorphic by application convention, validated in
 * ExamGroupService, not the database).
 */
class ExamGroupComponentModel extends CI_Model
{
    private const SELECT_COLUMNS = 'id, fk_group_id, member_type, member_id, weight, sort_order';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function add(int $groupId, array $data): int
    {
        $this->db->insert('exammgmt_exam_group_components', [
            'fk_group_id' => $groupId,
            'member_type' => (string) $data['member_type'],
            'member_id' => (int) $data['member_id'],
            'weight' => isset($data['weight']) ? (float) $data['weight'] : null,
            'sort_order' => (int) ($data['sort_order'] ?? 0)
        ]);

        return (int) $this->db->insert_id();
    }

    public function remove(int $groupId, int $componentId): bool
    {
        $this->db->where('fk_group_id', $groupId)->where('id', $componentId)->delete('exammgmt_exam_group_components');

        return $this->db->affected_rows() > 0;
    }

    /**
     * @return array<int,array<string,mixed>> ordered by sort_order
     */
    public function listForGroup(int $groupId): array
    {
        return $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_exam_group_components')
            ->where('fk_group_id', $groupId)
            ->order_by('sort_order', 'ASC')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * True when $groupId appears anywhere in $candidateGroupId's member
     * tree - used to reject a group being added as its own (direct or
     * indirect) descendant before it is inserted.
     */
    public function groupAppearsInTree(int $rootGroupId, int $groupId): bool
    {
        if ($rootGroupId === $groupId) {
            return true;
        }

        foreach ($this->listForGroup($rootGroupId) as $member) {
            if ($member['member_type'] === 'group' && $this->groupAppearsInTree((int) $member['member_id'], $groupId)) {
                return true;
            }
        }

        return false;
    }
}
