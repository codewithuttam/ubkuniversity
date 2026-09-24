<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over report_card_exams. Tenant/branch scoping is always
 * passed in by the caller (service layer) - this model never resolves
 * JWT/branch identity itself.
 */
class ReportCardExamModel extends CI_Model
{
    private const SELECT_COLUMNS = 'id, fk_branch_id, session_id, fk_exam_id, exam_name, '
        . 'exam_code, exam_type, exam_date_start, exam_date_end, description, status, created_by, created_at, updated_at';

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
        
        $this->db->insert('report_card_exams', $data);
        return (int) $this->db->insert_id();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function update(int $id, int $branchId, array $data): bool
    {
        $this->db->update('report_card_exams', $data, ['id' => $id, 'fk_branch_id' => $branchId]);

        return $this->db->affected_rows() > 0;
    }

    public function updateStatus(int $id, int $branchId, string $status): bool
    {
        return $this->update($id, $branchId, ['status' => $status]);
    }

    public function delete(int $id, int $branchId): bool
    {
        $this->db->delete('report_card_exams', ['id' => $id, 'fk_branch_id' => $branchId]);

        return $this->db->affected_rows() > 0;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id, int $branchId): ?array
    {
        $row = $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('report_card_exams')
            ->where('id', $id)
            ->where('fk_branch_id', $branchId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row !== null ? $row : null;
    }

    /**
     * @param array<string,mixed> $filters optional: session_id, status
     * @return array<int,array<string,mixed>>
     */
    public function list(int $branchId, array $filters, int $limit, int $offset): array
    {
        $this->applyListFilters($branchId, $filters);

        return $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('report_card_exams')
            ->order_by('created_at', 'DESC')
            ->limit($limit, $offset)
            ->get()
            ->result_array();
    }

    /**
     * @param array<string,mixed> $filters
     */
    public function countForBranch(int $branchId, array $filters): int
    {
        $this->applyListFilters($branchId, $filters);

        return $this->db->from('report_card_exams')->count_all_results();
    }

    public function codeExists(int $branchId, string $code, ?int $excludeId = null): bool
    {
        $this->db
            ->from('report_card_exams')
            ->where('fk_branch_id', $branchId)
            ->where('exam_code', $code);

        if ($excludeId !== null) {
            $this->db->where('id !=', $excludeId);
        }

        return $this->db->get()->num_rows() > 0;
    }

    public function nameExists(int $branchId, int $sessionId, string $name, ?int $excludeId = null): bool
    {
        $this->db
            ->from('report_card_exams')
            ->where('fk_branch_id', $branchId)
            ->where('session_id', $sessionId)
            ->where('LOWER(exam_name)', strtolower(trim($name)));

        if ($excludeId !== null) {
            $this->db->where('id !=', $excludeId);
        }

        return $this->db->get()->num_rows() > 0;
    }

    /**
     * @param array<string,mixed> $filters
     */
    private function applyListFilters(int $branchId, array $filters): void
    {
        $this->db->where('fk_branch_id', $branchId);

        if (!empty($filters['session_id'])) {
            $this->db->where('session_id', (int) $filters['session_id']);
        }

        if (!empty($filters['status'])) {
            $this->db->where('status', $filters['status']);
        }
    }
}
