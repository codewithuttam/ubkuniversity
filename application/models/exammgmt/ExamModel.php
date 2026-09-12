<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_exams. Every read that a controller/service
 * exposes to a tenant is scoped by fk_branch_id; internal engine
 * lookups (e.g. resolving a parent exam by id while walking a group)
 * use findById() without branch scoping since the caller has already
 * validated ownership of the exam that pointed at it.
 */
class ExamModel extends CI_Model
{
    private const SELECT_COLUMNS = 'id, fk_branch_id, session_id, class_id, name, exam_kind, '
        . 'parent_exam_id, exam_date_start, exam_date_end, status, created_by, created_at, updated_at';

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
        $this->db->insert('exammgmt_exams', [
            'fk_branch_id' => (int) $data['fk_branch_id'],
            'session_id' => (int) $data['session_id'],
            'class_id' => (int) $data['class_id'],
            'name' => (string) $data['name'],
            'exam_kind' => (string) ($data['exam_kind'] ?? 'main'),
            'parent_exam_id' => isset($data['parent_exam_id']) ? (int) $data['parent_exam_id'] : null,
            'exam_date_start' => $data['exam_date_start'] ?? null,
            'exam_date_end' => $data['exam_date_end'] ?? null,
            'created_by' => $data['created_by'] ?? null
        ]);

        return (int) $this->db->insert_id();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function update(int $examId, int $branchId, array $data): void
    {
        $this->db
            ->where('id', $examId)
            ->where('fk_branch_id', $branchId)
            ->update('exammgmt_exams', [
                'name' => (string) $data['name'],
                'exam_date_start' => $data['exam_date_start'] ?? null,
                'exam_date_end' => $data['exam_date_end'] ?? null
            ]);
    }

    public function updateStatus(int $examId, int $branchId, string $status): void
    {
        $this->db
            ->where('id', $examId)
            ->where('fk_branch_id', $branchId)
            ->update('exammgmt_exams', ['status' => $status]);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $examId, int $branchId): ?array
    {
        $row = $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_exams')
            ->where('id', $examId)
            ->where('fk_branch_id', $branchId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * Unscoped lookup by id, for internal engine use only (e.g.
     * resolving a group member or a parent exam whose ownership was
     * already validated via the exam/group that referenced it).
     *
     * @return array<string,mixed>|null
     */
    public function findById(int $examId): ?array
    {
        $row = $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_exams')
            ->where('id', $examId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * The Assessment exam linked to this Main exam, if any.
     *
     * @return array<string,mixed>|null
     */
    public function childAssessmentExam(int $mainExamId): ?array
    {
        $row = $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_exams')
            ->where('parent_exam_id', $mainExamId)
            ->where('exam_kind', 'assessment')
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * @param array<string,mixed> $filters optional: session_id, class_id, exam_kind, status
     * @return array<int,array<string,mixed>>
     */
    public function listForBranch(int $branchId, array $filters, int $limit, int $offset): array
    {
        $this->applyFilters($branchId, $filters);

        return $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_exams')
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

        return (int) $this->db->from('exammgmt_exams')->count_all_results();
    }

    /**
     * @param array<string,mixed> $filters
     */
    private function applyFilters(int $branchId, array $filters): void
    {
        $this->db->where('fk_branch_id', $branchId);

        foreach (['session_id', 'class_id', 'exam_kind', 'status'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $this->db->where($field, $filters[$field]);
            }
        }
    }
}
