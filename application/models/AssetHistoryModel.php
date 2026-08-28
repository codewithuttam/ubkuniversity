<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetHistoryModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function record(int $branchID, int $assetID, string $action, array $oldValue, array $newValue, ?int $performedBy, string $remarks = ''): int
    {
        $this->db->insert('asset_history', [
            'fk_branchID' => $branchID,
            'asset_id' => $assetID,
            'action' => $action,
            'old_value' => json_encode($oldValue),
            'new_value' => json_encode($newValue),
            'performed_by' => $performedBy,
            'remarks' => $remarks,
        ]);

        return (int) $this->db->insert_id();
    }

    public function listByAsset(int $branchID, int $assetID): array
    {
        $this->db->select('*');
        $this->db->from('asset_history');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('asset_id', $assetID);
        $this->db->order_by('id', 'desc');
        return $this->db->get()->result_array();
    }
}
