<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class SettingsModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }
    public function update_settings($settingsDate,$branch_id)
    {
        $this->db->where('fk_branchId',$branch_id);
        return $this->db->update('settings' ,$settingsDate);
    }

    
}

