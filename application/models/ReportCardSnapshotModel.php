<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over report_card_snapshots, the "calculate once, store the
 * result" cache for a student's report-card data - see
 * database/report_card_module.sql section 3 for why it's keyed on
 * (branch, exam, student) and invalidated only by template_hash. Mirrors
 * ReportCardModel's style: parameterized upserts, never string-interpolated
 * SQL.
 */
class ReportCardSnapshotModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $branchId, int $examId, int $studentId): ?array
    {
        $row = $this->db
            ->select('fk_template_id, template_hash, snapshot_json, warnings_json, generated_at, generated_by')
            ->from('report_card_snapshots')
            ->where('fk_branch_id', $branchId)
            ->where('fk_exam_id', $examId)
            ->where('student_id', $studentId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row !== null ? $row : null;
    }

    /**
     * @param array<string,mixed> $data must include fk_branch_id, fk_exam_id and student_id
     */
    public function upsert(array $data): void
    {
        $columns = array_keys($data);
        $values = array_values($data);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $updateClause = implode(', ', array_map(
            static fn (string $column): string => "`{$column}` = VALUES(`{$column}`)",
            array_diff($columns, ['fk_branch_id', 'fk_exam_id', 'student_id'])
        ));

        $sql = 'INSERT INTO report_card_snapshots (`' . implode('`, `', $columns) . '`) '
            . 'VALUES (' . $placeholders . ') '
            . 'ON DUPLICATE KEY UPDATE ' . $updateClause;

        $this->db->query($sql, $values);
    }
}
