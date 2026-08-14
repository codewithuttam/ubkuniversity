<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class LibraryManagmentModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * Insert-or-update the single library_settings row for a branch.
     *
     * @param array<string,mixed> $data Expects fk_branch_id, maximum_renewal,
     *   allow_renewal_with_fine, allow_renewal_if_reserved, renewal_duration,
     *   created_by.
     * @return array{status:bool,action:string,id:int}
     */
    public function saveLibrarySettings(array $data): array
    {
        $branchId = (int) $data['fk_branch_id'];

        $existing = $this->db
            ->select('id')
            ->where('fk_branch_id', $branchId)
            ->get('library_settings')
            ->row_array();

        if ($existing) {
            return $this->updateLibrarySettings((int) $existing['id'], $data);
        }

        return $this->insertLibrarySettings($branchId, $data);
    }

    /**
     * @param array<string,mixed> $data
     */
    private function updateLibrarySettings(int $id, array $data): array
    {
        $success = $this->db->where('id', $id)->update('library_settings', [
            'maximum_renewal' => $data['maximum_renewal'],
            'allow_renewal_with_fine' => $data['allow_renewal_with_fine'],
            'allow_renewal_if_reserved' => $data['allow_renewal_if_reserved'],
            'renewal_duration' => $data['renewal_duration'],
            'updated_by' => $data['created_by'],
        ]);

        return [
            'status' => (bool) $success,
            'action' => 'update',
            'id' => $id,
        ];
    }

    /**
     * @param array<string,mixed> $data
     */
    private function insertLibrarySettings(int $branchId, array $data): array
    {
        $success = $this->db->insert('library_settings', [
            'fk_branch_id' => $branchId,
            'maximum_renewal' => $data['maximum_renewal'],
            'allow_renewal_with_fine' => $data['allow_renewal_with_fine'],
            'allow_renewal_if_reserved' => $data['allow_renewal_if_reserved'],
            'renewal_duration' => $data['renewal_duration'],
            'created_by' => $data['created_by'],
        ]);

        return [
            'status' => (bool) $success,
            'action' => 'insert',
            'id' => (int) $this->db->insert_id(),
        ];
    }
}
