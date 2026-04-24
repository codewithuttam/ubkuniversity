<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class Test_db_switch extends CI_Controller {

    public function index()
    {
        $this->load->database();
        $db_name = $this->db->database;
        
        // Return JSON response
        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => 'success',
                'connected_database' => $db_name,
                'is_tenant_db' => ($db_name === 'tenant_db_1'),
                'message' => ($db_name === 'tenant_db_1') ? 'Successfully switched to Tenant DB!' : 'Still on Master DB (Check token or mapping)'
            ]));
    }
}
