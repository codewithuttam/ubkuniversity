<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_remarks - free-text per-student remarks,
 * same owner_type/owner_id convention as CoScholasticMarkModel.
 */
class RemarksModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function upsert(string $ownerType, int $ownerId, int $studentId, ?string $remarks): void
    {
        $existing = $this->db
            ->select('id')
            ->from('exammgmt_remarks')
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->where('student_id', $studentId)
            ->limit(1)
            ->get()
            ->row_array();

        if ($existing !== null) {
            $this->db->where('id', $existing['id'])->update('exammgmt_remarks', ['remarks' => $remarks]);

            return;
        }

        $this->db->insert('exammgmt_remarks', [
            'owner_type' => $ownerType,
            'owner_id' => $ownerId,
            'student_id' => $studentId,
            'remarks' => $remarks
        ]);
    }

    public function find(string $ownerType, int $ownerId, int $studentId): ?string
    {
        $row = $this->db
            ->select('remarks')
            ->from('exammgmt_remarks')
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->where('student_id', $studentId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row['remarks'] ?? null;
    }
}
