<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_co_scholastic_marks. Entered once at the
 * top-level reporting unit - owner_type='group' for a Type A
 * term/annual group, owner_type='exam' for a Type B Main exam (see
 * exammgmt_module.sql's note on this table).
 */
class CoScholasticMarkModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function upsert(string $ownerType, int $ownerId, int $areaId, int $studentId, ?float $marksValue): void
    {
        $existing = $this->db
            ->select('id')
            ->from('exammgmt_co_scholastic_marks')
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->where('area_id', $areaId)
            ->where('student_id', $studentId)
            ->limit(1)
            ->get()
            ->row_array();

        if ($existing !== null) {
            $this->db->where('id', $existing['id'])->update('exammgmt_co_scholastic_marks', ['marks_value' => $marksValue]);

            return;
        }

        $this->db->insert('exammgmt_co_scholastic_marks', [
            'owner_type' => $ownerType,
            'owner_id' => $ownerId,
            'area_id' => $areaId,
            'student_id' => $studentId,
            'marks_value' => $marksValue
        ]);
    }

    /**
     * @return array<int,array<string,mixed>> every area's mark for one student under one owner
     */
    public function listForOwnerStudent(string $ownerType, int $ownerId, int $studentId): array
    {
        return $this->db
            ->select('id, area_id, marks_value')
            ->from('exammgmt_co_scholastic_marks')
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->where('student_id', $studentId)
            ->get()
            ->result_array();
    }

    /**
     * @return array<int,array<string,mixed>> every student's mark for one area under one owner
     */
    public function listForOwnerArea(string $ownerType, int $ownerId, int $areaId): array
    {
        return $this->db
            ->select('id, student_id, marks_value')
            ->from('exammgmt_co_scholastic_marks')
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->where('area_id', $areaId)
            ->get()
            ->result_array();
    }
}
