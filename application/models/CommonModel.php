<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class CommonModel extends CI_Model
{
    protected $masterdb;
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
        $this->masterdb = $this->load->database('master', true);
    }
    public function index()
    {
        return 1;
    }

    public function data_insert(string $table, array $insert_array)
    {
        $this->db->insert($table, $insert_array);
        return $this->db->insert_id();
    }
    public function data_update(string $table, array $set_array, array $condition)
    {
        $this->db->update($table, $set_array, $condition);
        return $this->db->affected_rows();
    }
    public function data_update_insert(string $table, array $set_array, array $condition)
    {
        $this->db->where($condition);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $this->db->update($table, $set_array, $condition);
            return true;
        } else {
            $this->db->insert($table, $set_array);
            return true;
        }
    }
    public function update_attendance($data)
    {
        $sessionID = $data['student_session_id'];
        $date = $data['date'];
        $update_data = array('outtime' => $data['outtime'], 'status' => 'OUT');
        $this->db->where('student_session_id', $sessionID);
        $this->db->where('date', $date);
        if ($this->db->update('student_attendences', $update_data)) {
            return true;
        } else {
            return false;
        }
    }
    public function insert_attendance($data)
    {
        $sessionID = $data['student_session_id'];
        $date = $data['date'];
        $this->db->select('*');
        $this->db->from('student_attendences');
        $this->db->where('student_session_id', $sessionID);
        $this->db->where('date', $date);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return true;
        } else {
            $this->db->insert('student_attendences', $data);
            return true;
        }
    }
    public  function data_remove($table, $condition)
    {
        $this->db->delete($table, $condition);
        return true;
    }
    public function data_remove_where_in($table, $col, $val)
    {
        $this->db->where_in($col, $val);
        if ($this->db->delete($table)) {
            return true;
        } else {
            return false;
        }
    }
    public function user_data_insert($table, $insert_array)
    {
        $this->db->insert($table, $insert_array);
        return true;
    }
    public function fetch_by_where($table, $cond, $val)
    {
        $this->db->select('*');
        $this->db->where($cond, $val);
        $this->db->from($table);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function fetch_all_table_new($table, $condition)
    {
        $this->db->select('*');
        $this->db->where($condition);
        $this->db->from($table);
        $query = $this->db->get();
        return $query->result_array();
    }

    public function fetch_all($table)
    {
        $this->db->select('*');
        $this->db->from($table);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function fetch_all_table_Pagination($table, $condition, $perPage, $offset)
    {
        $this->db->select('*');
        $this->db->where($condition);
        $this->db->from($table);
        $this->db->limit($perPage, $offset);
        $this->db->order_by('id', 'desc');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getdatabyID($table, $condition)
    {
        $this->db->select('*');
        $this->db->where($condition);
        $this->db->from($table);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getNamesOnlyById($branch_id, $ids, $table, $select)
    {
        $this->db->select($select);
        $this->db->from($table);
        $this->db->where('fk_branchID', $branch_id);
        $this->db->where_in('id', $ids);
        $query = $this->db->get();
        $result = $query->num_rows();
        $names = [];
        if ($result > 0) {
            $data =  $query->result_array();
            foreach ($data as $dt) {
                array_push($names, $dt[$select]);
            }
            return $names;
        } else {
            return false;
        }
    }
    public function getimagebyID($select, $table, $condition)
    {
        $this->db->select($select);
        $this->db->where($condition);
        $this->db->from($table);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function fetch_all_table_RowCount($table, $condition)
    {
        $this->db->select('*');
        $this->db->where($condition);
        $this->db->from($table);
        $query = $this->db->get();
        return $query->num_rows(); 
    }
    public function checkIsExist($table, $condition)
    {
        $this->db->select('id');
        $this->db->from($table);
        $this->db->where($condition);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return true;
        } else {
            return false;
        }
    }
    public function checkIsExistEdit($table, $condition, $id)
    {
        $this->db->select('id');
        $this->db->from($table);
        $this->db->where($condition);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result == 1) {
            $data = $query->result_array();
            if ($data[0]['id'] == $id) {
                return false;
            } else {
                return true;
            }
        } else {
            return false;
        }
    }
    public function withpaginationJoin($table, $join_table, $join_condition, $condition, $offset, $perPage)
    {
        $this->db->select('*');
        $this->db->where($condition);
        $this->db->from($table);
        $this->db->join($join_table, $join_condition);
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function fetch_walltebal_byid($user_id)
    {
        $this->db->select('wallet,phone_no,email');
        $this->db->where('id', $user_id);
        $this->db->from('fooddelivery_users');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function delete_item($table, $con, $val)
    {

        $this->db->where($con, $val);
        $this->db->delete($table);
        return $this->db->affected_rows();
    }
    public function select_settings()
    {
        $this->db->select('*');
        $this->db->from('settings');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function fetchfrontofficetable($table, $branchID, $offset, $perPage)
    {
        $this->db->select('*');
        $this->db->from($table);
        $this->db->where('fk_branchID', $branchID);
        $this->db->limit($perPage, $offset);
        $this->db->order_by("id", "desc");
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getTotalRows($table, $branchID)
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->from($table);
        $query = $this->db->get();
        return $query->num_rows();
    }
    public function getTotalRowsWithconduction($table, $condition)
    {
        $this->db->where($condition);
        $this->db->from($table);
        $query = $this->db->get();
        return $query->num_rows();
    }
    public function getstaffteacher($branchID)
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('fk_roleid', 3);
        $this->db->from('staff');
        $query = $this->db->get();
        return $query->num_rows();
    }
    public function fetchalldropdown($table, $admin_id)
    {
        $this->db->select('*');
        $this->db->from($table);
        $this->db->where('fk_branchID', $admin_id);
        $this->db->order_by('id', 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getdropdown($table, $admin_id, $column_1, $column_2)
    {
        $this->db->select($column_1 . ' as value,' . $column_2 . ' as label');
        $this->db->from($table);
        $this->db->where('fk_branchID', $admin_id);
        $this->db->order_by($column_1, 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getdropdownaAll($table, $column_1, $column_2)
    {
        $this->db->select($column_1 . ' as value,' . $column_2 . ' as label');
        $this->db->from($table);
        $this->db->order_by($column_1, 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getproductdropdownwithdata($table, $admin_id, $column_1, $column_2)
    {
        $this->db->select($column_1 . ' as value,' . $column_2 . ' as label, (SELECT name FROM unit where id = ' . $table . '.unitID) as unit,price,unitID');
        $this->db->from($table);
        $this->db->where('fk_branchID', $admin_id);
        $this->db->order_by($column_1, 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function commonDropdown($table, $condition, $select)
    {
        $this->db->select($select);
        $this->db->from($table);
        if(!empty($condition)){
            $this->db->where($condition);
        }
        $query = $this->db->get();

        return $query->result_array();
         
    }
    public function fetchfrontofficeAllDdata($table, $branchID)
    {
        $this->db->select('*');
        $this->db->from($table);
        $this->db->where('fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function showalldata($table, $id, $branchID)
    {
        $this->db->select('*');
        $this->db->from($table);
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('id', $id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function dataupdateInsert($table, $arr, $condition)
    {
        $this->db->select('id');
        $this->db->where($condition);
        $q = $this->db->get($table);
        if ($q->num_rows() > 0) {
            $data= $q->result_array();
            $id= $data[0]['id'];
            $this->db->where('id', $id);
            return $this->db->update($table, $arr);
            
        } else {
             return $this->db->insert($table, $arr);
        }
    }
    public function getSchema($sub_domain)
    {
        $this->masterdb->select('schema_name');
        $this->masterdb->where('subdomain', $sub_domain);
        $this->masterdb->from('schools');
        $query = $this->masterdb->get();
        $result = $query->num_rows();
        if($result>0)
        {
            $row = $query->row();
            return $row->schema_name;
        }
        else{
            return false;
        }
    }

    public function connectTenantDatabase($schemaName)
    {
        if (!is_string($schemaName) || $schemaName === '') {
            return false;
        }

        if (!preg_match('/^[a-zA-Z0-9_\\-]+$/', $schemaName)) {
            return false;
        }

        $ci =& get_instance();
        if (isset($ci->db) && is_object($ci->db) && isset($ci->db->database) && $ci->db->database === $schemaName) {
            return true;
        }

        if (isset($ci->db) && is_object($ci->db)) {
            /** @var CI_DB_query_builder $tenantDbToClose */
            $tenantDbToClose = $ci->db;
            $tenantDbToClose->close();
        }

        $db = array();
        include(APPPATH . 'config/database.php');
        if (!isset($db['default']) || !is_array($db['default'])) {
            return false;
        }

        $config = $db['default'];
        $config['database'] = $schemaName;
        $tenantDb = $ci->load->database($config, true);
        if (!is_object($tenantDb)) {
            return false;
        }

        $ci->db = $tenantDb;

        return true;
    }
    
}
