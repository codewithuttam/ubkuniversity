<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Permanent record of per-item failures for a background job (e.g. one
 * staff member's attendance.report processing). Generic across job types -
 * item_type/item_id name whatever unit of work the handler processes.
 */
class BackgroundJobErrorModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function insertError(array $data): bool
    {
        return $this->db->insert('background_job_errors', $data);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function getByJobId(string $jobId, int $limit = 100, int $offset = 0): array
    {
        return $this->db
            ->where('job_id', $jobId)
            ->order_by('id', 'ASC')
            ->limit($limit, $offset)
            ->get('background_job_errors')
            ->result_array();
    }

    public function countByJobId(string $jobId): int
    {
        return (int) $this->db
            ->where('job_id', $jobId)
            ->count_all_results('background_job_errors');
    }
}
