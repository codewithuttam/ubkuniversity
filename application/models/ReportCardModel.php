<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over report_card_generations, the per-student generated-file
 * ledger for job_type "report_card.generate" - background_jobs/
 * background_job_errors have no file-output columns, so this table is the
 * source of truth for where each student's PDF ended up. Mirrors
 * BackgroundJobModel's style: parameterized upserts, never
 * string-interpolated SQL.
 */
class ReportCardModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @param array<string,mixed> $data must include job_id and student_id
     */
    public function upsertGenerated(array $data): void
    {
        $this->upsert(array_merge($data, [
            'status' => 'generated',
            'error_message' => null,
            'generated_at' => date('Y-m-d H:i:s')
        ]));
    }

    /**
     * @param array<string,mixed> $data must include job_id and student_id
     */
    public function upsertFailed(array $data): void
    {
        $this->upsert(array_merge($data, [
            'status' => 'failed',
            'file_path' => null,
            'file_name' => null,
            'generated_at' => null
        ]));
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function findByJobId(string $jobId): array
    {
        return $this->db
            ->select('student_id, status, file_path, file_name, error_message, generated_at')
            ->from('report_card_generations')
            ->where('job_id', $jobId)
            ->get()
            ->result_array();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findByJobAndStudent(string $jobId, int $studentId): ?array
    {
        $row = $this->db
            ->select('id, job_id, fk_branch_id, fk_exam_id, class_id, section_id, student_id, fk_template_id, status, file_path, file_name, error_message')
            ->from('report_card_generations')
            ->where('job_id', $jobId)
            ->where('student_id', $studentId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row !== null ? $row : null;
    }

    /**
     * @param array<string,mixed> $data
     */
    private function upsert(array $data): void
    {
        $columns = array_keys($data);
        $values = array_values($data);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $updateClause = implode(', ', array_map(
            static fn (string $column): string => "`{$column}` = VALUES(`{$column}`)",
            array_diff($columns, ['job_id', 'student_id'])
        ));

        $sql = 'INSERT INTO report_card_generations (`' . implode('`, `', $columns) . '`) '
            . 'VALUES (' . $placeholders . ') '
            . 'ON DUPLICATE KEY UPDATE ' . $updateClause;

        $this->db->query($sql, $values);
    }
}
