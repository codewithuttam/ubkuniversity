<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_exam_groups (Type A only: Term 1, Annual,
 * ...). Never stores a subject list - TypeAReportEngine always
 * resolves one from the group's members via ExamGroupComponentModel.
 */
class ExamGroupModel extends CI_Model
{
    private const SELECT_COLUMNS = 'id, fk_branch_id, session_id, class_id, name, report_type, '
        . 'weight_rule, exam_date_start, exam_date_end, status, created_at, updated_at';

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
        $this->db->insert('exammgmt_exam_groups', [
            'fk_branch_id' => (int) $data['fk_branch_id'],
            'session_id' => (int) $data['session_id'],
            'class_id' => (int) $data['class_id'],
            'name' => (string) $data['name'],
            'report_type' => (string) ($data['report_type'] ?? 'term'),
            'weight_rule' => (string) ($data['weight_rule'] ?? 'sum'),
            'exam_date_start' => $data['exam_date_start'] ?? null,
            'exam_date_end' => $data['exam_date_end'] ?? null
        ]);

        return (int) $this->db->insert_id();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function update(int $groupId, int $branchId, array $data): void
    {
        $this->db
            ->where('id', $groupId)
            ->where('fk_branch_id', $branchId)
            ->update('exammgmt_exam_groups', [
                'name' => (string) $data['name'],
                'report_type' => (string) ($data['report_type'] ?? 'term'),
                'weight_rule' => (string) ($data['weight_rule'] ?? 'sum'),
                'exam_date_start' => $data['exam_date_start'] ?? null,
                'exam_date_end' => $data['exam_date_end'] ?? null
            ]);
    }

    public function updateStatus(int $groupId, int $branchId, string $status): void
    {
        $this->db
            ->where('id', $groupId)
            ->where('fk_branch_id', $branchId)
            ->update('exammgmt_exam_groups', ['status' => $status]);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $groupId, int $branchId): ?array
    {
        $row = $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_exam_groups')
            ->where('id', $groupId)
            ->where('fk_branch_id', $branchId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * Unscoped lookup by id, for internal engine use only (resolving a
     * nested group member whose ownership was already validated via
     * the parent group that referenced it).
     *
     * @return array<string,mixed>|null
     */
    public function findById(int $groupId): ?array
    {
        $row = $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_exam_groups')
            ->where('id', $groupId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * @param array<string,mixed> $filters optional: session_id, class_id, status
     * @return array<int,array<string,mixed>>
     */
    public function listForBranch(int $branchId, array $filters, int $limit, int $offset): array
    {
        $this->applyFilters($branchId, $filters);

        return $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_exam_groups')
            ->order_by('id', 'DESC')
            ->limit($limit, $offset)
            ->get()
            ->result_array();
    }

    /**
     * @param array<string,mixed> $filters
     */
    public function countForBranch(int $branchId, array $filters): int
    {
        $this->applyFilters($branchId, $filters);

        return (int) $this->db->from('exammgmt_exam_groups')->count_all_results();
    }

    /**
     * @param array<string,mixed> $filters
     */
    private function applyFilters(int $branchId, array $filters): void
    {
        $this->db->where('fk_branch_id', $branchId);

        foreach (['session_id', 'class_id', 'status'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $this->db->where($field, $filters[$field]);
            }
        }
    }
}
