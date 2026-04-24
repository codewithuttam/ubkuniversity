<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class Settings_model extends CI_Model
{
    function __construct()
    {
        $this->load->database();
        parent::__construct();
    }
    public function update_settings($settingsDate,$branch_id)
    {
        $this->db->where('fk_branchId',$branch_id);
        if($this->db->update('settings',$settingsDate))
        {
             return true;
        }else{
             return false;
        }
    }

    
}
?>
