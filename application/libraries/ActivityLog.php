<?php
defined('BASEPATH') || exit('No direct script access allowed');

class ActivityLog
{
    protected $ci;

    public function __construct()
    {
        $this->ci =& get_instance();
    }

    /*
    |--------------------------------------------------------------------------
    | Save Activity Log
    |--------------------------------------------------------------------------
    */
    public function save($data = [])
    {
        $oldData = $data['old_data'] ?? [];
        $newData = $data['new_data'] ?? [];

        $changes = $this->generateChanges($oldData, $newData);

        // If no changes found
        if (empty($changes) && $data['action_type'] == 'UPDATE') {
            return false;
        }

        $insertData = [
            'user_id'     => $data['user_id'] ?? null,
            'user_type'   => $data['user_type'] ?? null,
            'module'      => $data['module'] ?? '',
            'action_type' => $data['action_type'] ?? '',
            'record_id'   => $data['record_id'] ?? null,
            'changes'     => json_encode($changes),
            'remarks'     => $data['remarks'] ?? '',
            'ip_address'  =>$_SERVER['REMOTE_ADDR'] ?? '',
            'created_at'  => date('Y-m-d H:i:s')
        ];

        return $this->ci->db->insert('activity_logs', $insertData);
    }

    /*
    |--------------------------------------------------------------------------
    | Generate Changed Fields
    |--------------------------------------------------------------------------
    */
    private function generateChanges($oldData, $newData)
    {
        $changes = [];

        foreach ($newData as $field => $newValue) {

            // Ignore these fields
            if (in_array($field, ['updated_at', 'created_at'])) {
                continue;
            }

            $oldValue = $oldData[$field] ?? '';

            $oldValue = trim((string)$oldValue);
            $newValue = trim((string)$newValue);

            if ($oldValue != $newValue) {

                $changes[$field] = [
                    'old' => $oldValue,
                    'new' => $newValue
                ];
            }
        }

        return $changes;
    }
}
