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

        $cookieSchema = isset($_COOKIE['tenant_schema']) ? $_COOKIE['tenant_schema'] : null;
        $cookieBranchID = isset($_COOKIE['tenant_branch_id']) ? $_COOKIE['tenant_branch_id'] : null;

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
                                    ->from('schools')
                                    ->where('id', $branchID)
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
                            setcookie('tenant_schema', $schemaName, time() + 86400 * 30, '/');
                            setcookie('tenant_branch_id', (string) $branchID, time() + 86400 * 30, '/');
                        }
                    }
                }
            } catch (Exception $e) {
                // Token invalid, ignore and stay on default DB
                log_message('error', 'Db_switcher error: ' . $e->getMessage());
            }
        } else {
            $schemaName = null;
            $branchID = null;

            if (is_string($cookieSchema) && $cookieSchema !== '') {
                $schemaName = $cookieSchema;
            }

            if ($schemaName === null) {
                if (is_numeric($cookieBranchID)) {
                    $branchID = (int) $cookieBranchID;
                }
            }

            if ($schemaName !== null && preg_match('/^[a-zA-Z0-9_\\-]+$/', $schemaName)) {
                if (!isset($CI->db)) {
                    $CI->load->database();
                }

                $CI->db->close();
                include(APPPATH . 'config/database.php');
                $config = $db['default'];
                $config['database'] = $schemaName;
                $CI->db = $CI->load->database($config, TRUE);
                if (!defined('TENANT_DB_ACTIVE')) {
                    define('TENANT_DB_ACTIVE', true);
                }
            } elseif ($branchID !== null && $branchID > 0) {
                if (!isset($CI->db)) {
                    $CI->load->database();
                }

                $query = $CI->db->select('schema_name')
                                ->from('schools')
                                ->where('id', $branchID)
                                ->get();

                if ($query && $query->num_rows() > 0) {
                    $row = $query->row();
                    $schemaName = $row->schema_name;
                    if (is_string($schemaName) && $schemaName !== '' && preg_match('/^[a-zA-Z0-9_\\-]+$/', $schemaName)) {
                        $CI->db->close();
                        include(APPPATH . 'config/database.php');
                        $config = $db['default'];
                        $config['database'] = $schemaName;
                        $CI->db = $CI->load->database($config, TRUE);
                        if (!defined('TENANT_DB_ACTIVE')) {
                            define('TENANT_DB_ACTIVE', true);
                        }

                        setcookie('tenant_schema', $schemaName, time() + 86400 * 30, '/');
                        setcookie('tenant_branch_id', (string) $branchID, time() + 86400 * 30, '/');
                    }
                }
            }
        }
    }
}
