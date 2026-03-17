<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Db_switcher {

    public function initialize() {
        $CI =& get_instance();

        // Check for Authorization header
        $headers = $CI->input->request_headers();
        $token = null;

        // Case-insensitive header check
        foreach ($headers as $key => $value) {
            if (strtolower($key) === 'authorization') {
                $token = $value;
                break;
            }
        }

        if ($token) {
            // Remove 'Bearer ' if present
            if (strpos($token, 'Bearer ') === 0) {
                $token = substr($token, 7);
            }

            // Load CreatorJwt library if not loaded
            if (!class_exists('CreatorJwt')) {
                require_once APPPATH . 'libraries/CreatorJwt.php';
            }

            try {
                $jwtLib = new CreatorJwt();
                $decoded = $jwtLib->DecodeToken($token);

                if (isset($decoded['branchID'])) {
                    $branchID = $decoded['branchID'];

                    // Ensure database library is loaded
                    if (!isset($CI->db)) {
                        $CI->load->database();
                    }

                    // Use the existing connection (Master) to find schema
                    // We assume 'master_table' contains the schema_name as per requirements
                    
                    $query = $CI->db->select('schema_name')
                                    ->from('master_table')
                                    ->where('branch_id', $branchID)
                                    ->get();

                    if ($query && $query->num_rows() > 0) {
                        $row = $query->row();
                        $schemaName = $row->schema_name;

                        if (!empty($schemaName)) {
                            // Switch to Tenant DB
                            $CI->db->close();
                            
                            // Load database config
                            include(APPPATH . 'config/database.php');
                            $config = $db['default'];
                            $config['database'] = $schemaName;
                            
                            // Reconnect to Tenant DB
                            $CI->db = $CI->load->database($config, TRUE);
                            
                            // Define constant for reference
                            if (!defined('TENANT_DB_ACTIVE')) {
                                define('TENANT_DB_ACTIVE', true);
                            }
                        }
                    }
                }
            } catch (Exception $e) {
                // Token invalid, ignore and stay on default DB
                log_message('error', 'Db_switcher error: ' . $e->getMessage());
            }
        }
    }
}
