<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class BranchModel extends CI_Model
{
    protected $masterdb;

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        // Load master database connection for branch/admin related queries
        $this->masterdb = $this->load->database('master', true);
    }

    public function BranchLogin_old($email)
    {
        $this->db->select('*');
        $this->db->from('branch');
        $this->db->where('email', $email);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function BranchLoginSwichDb($email, $password)
    {
        $schemaName = null;
        $branchID = null;

        $this->masterdb->select('id,schema_name,password');
        $this->masterdb->from('schools');
        $this->masterdb->where('email', $email);
        $query = $this->masterdb->get();

        if ($query->num_rows() > 0) {
            $row = $query->row();
            $branchID = $row->id;
            $schemaName = $row->schema_name;
            $dbPassword = $row->password;
            if (!password_verify($password, $dbPassword)) {
                return false;
            }
        }

        if ($schemaName === null || $schemaName === '') {
            return false;
        }

        if (!preg_match('/^[a-zA-Z0-9_\\-]+$/', $schemaName)) {
            return false;
        }

        if (!$this->connectTenantDatabase($schemaName)) {
            return false;
        }

        return array(
            'branch_id' => (int) $branchID,
            'schema_name' => $schemaName
        );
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
            /** @var CI_DB_driver $currentDb */
            $currentDb = $ci->db;
            $currentDb->close();
        }

        include(APPPATH . 'config/database.php');
        $config = $db['default'];
        $config['database'] = $schemaName;

        $ci->db = $this->load->database($config, true);

        return isset($ci->db) && is_object($ci->db);
    }
    public function BranchLogin($email)
    {
        $sql = "
            SELECT branch.branch_name, branch.erp_type,branch.email,branch.conatct_number as contact_no, branch.branch_id as branch_id, branch.type_branch, branch.password, branch.branch_id as ID, branch.genrall_settings as branch_general_settings
            FROM branch
            WHERE email = ? OR conatct_number = ?
            UNION
            SELECT staff.name as staff_name, '',staff.email,staff.contact_no, staff.fk_branchID as branch_id, staff.fk_roleid, staff.password, staff.id as ID, staff.is_active as branch_general_settings
            FROM staff
            WHERE email = ? OR contact_no = ?
        ";
        $query = $this->db->query($sql, array($email, $email, $email, $email));
        return $query->result_array();
    }

        public function staffErpLogin($contact_no)
    {
        $this->db->select('staff.id as branch_id, CONCAT(staff.name, " ", staff.surname) AS branch_name,staff.fk_roleid as type_branch,staff.is_active');
        $this->db->from('staff');
        $this->db->where('staff.contact_no', $contact_no);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function branchdetailsStudents($branchID)
    {
        $this->db->select('branch_name,email,location_name,conatct_person,branch_logo,conatct_number');
        $this->db->from('branch');
        $this->db->where('branch_id', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getAdminId($branchID)
    {
        $this->db->select('fk_admin_id,admin.admin_type');
        $this->db->from('branch');
        $this->db->join('admin', 'admin.id = branch.fk_admin_id', 'left');
        $this->db->where('branch_id', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function genral_settings($branchID)
    {
        // Settings are in Tenant DB
        $this->db->select('settings.currency_symbol as currency_symbol, settings.*,currency.symbol as  currency_icon,academy_years.*,country_code.*');
        $this->db->from('settings');
        $this->db->join('academy_years', 'academy_years.id = settings.session_id', 'left');
        $this->db->join('inoutsettings', 'inoutsettings.fk_adminid = settings.fk_branchId', 'left');
        $this->db->join('currency', 'currency.id = settings.currency', 'left');
        $this->db->join('country_code', 'country_code.id = settings.country_code', 'left');
        $this->db->where('settings.fk_branchId', $branchID);
        $this->db->where('academy_years.status', 'Active');
        $query = $this->db->get();
        //echo $this->db->last_query();exit;
        return $query->result_array();
    }
    public function academy_session($branchID)
    {
        // Academy years are in Tenant DB
        $this->db->select('*');
        $this->db->from('academy_years');
        $this->db->where('academy_years.fk_branchId', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return [];
        }
    }
    public function active_academy_session($branchID)
    {
        $this->db->select('*');
        $this->db->from('academy_years');
        $this->db->where('academy_years.status', 'Active');
        $this->db->where('academy_years.fk_branchId', $branchID);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function active_session($branchID)
    {
        $this->db->select('session_id');
        $this->db->from('settings');
        $this->db->where('settings.fk_branchId', $branchID);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function addfeereceipt($table, $insert_array, $branchID)
    {
        // Fees are likely in Tenant DB
        $this->db->select('*');
        $this->db->from($table);
        $this->db->where('fk_branchId', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $this->db->set($insert_array);
            $this->db->where('fk_branchId', $branchID);
            $this->db->update($table);
            return true;
        } else {
            $this->db->insert($table, $insert_array);
            return $this->db->insert_id();
        }
    }

    public function addbranch($branchDetails)
    {
        $this->db->select('*');
        $this->db->from('branch');
        $this->db->where('email', $branchDetails['email']);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return false;
        } else {
            $this->db->insert('branch', $branchDetails);
            return $this->db->insert_id();
        }
    }
    public function editbranch($branchDetails, $id)
    {
        $this->db->where('branch_id', $id);
        $this->db->update('branch', $branchDetails);

        $this->db->where('fk_branchID', $id);
        $this->db->delete('menu_permission');

        $this->db->where('branch_id', $id);
        $this->db->delete('branch_service');
        return 1;
    }
    public function getbranchservices($branchID, $type)
    {
        $this->db->select('services.' . $type);
        $this->db->from('branch_service');
        $this->db->join('services', 'services.id = branch_service.service_id');
        $this->db->where('branch_service.branch_id', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $ids = array_column($query->result_array(), $type);
            return $ids;
        } else {
            return false;
        }
    }
    public function getbranchPermissions($branchID, $type)
    {
        $this->db->select('menus.' . $type);
        $this->db->from('menu_permission');
        $this->db->join('menus', 'menus.menu_id = menu_permission.menu_id');
        $this->db->where('menu_permission.fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return array_column($query->result_array(), $type);
           
        } else {
            return false;
        }
    }
    public function getbranchData($branchID)
    {
        $this->db->select('*');
        $this->db->from('branch');
        $this->db->where('branch_id', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getbranchDataFirstTime($branchID)
    {
        $this->db->select('branch.branch_name,branch.branch_id as branch_id,branch.type_branch,branch.password,branch.branch_id as ID,branch.genrall_settings as branch_general_settings');
        $this->db->from('branch');
        $this->db->where('branch_id', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getbranchDataFirstTimemulti($branchID)
    {
        $this->db->select('branch.branch_name,branch.branch_id as branch_id,branch.type_branch,branch.password,branch.branch_id as ID,branch.genrall_settings as branch_general_settings');
        $this->db->from('branch');
        $this->db->where('branch_id', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getbranchGeneralSettings($branchID)
    {
        $this->db->select('branch.branch_name,branch.branch_id as branch_id,branch.type_branch,branch.password,branch.branch_id as ID,branch.genrall_settings as branch_general_settings');
        $this->db->from('branch');
        $this->db->where('branch_id', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function changeBranchPassword(int $branchID, array $newPasswordArray, string $oldPassword)
    {
        $this->masterdb->trans_start();

        $this->masterdb->select('password');
        $this->masterdb->from('schools');
        $this->masterdb->where('id', $branchID);
        $query = $this->masterdb->get();

        if ($query->num_rows() !== 1) {
            $this->masterdb->trans_rollback();
            return false;
        }

        $hashPassword = $query->row()->password;
        if (!password_verify($oldPassword, $hashPassword)) {
            $this->masterdb->trans_rollback();
            return false;
        }

        $this->masterdb->where('id', $branchID);
        if($this->masterdb->update('schools', $newPasswordArray))
        {
            $this->db->update('branch', $newPasswordArray);
        }

        $this->masterdb->trans_complete();


        return $this->masterdb->trans_status();
    }

    public function getroletabelforBranch($BranchID)
    {
        $this->db->select('fk_admin_id');
        $this->db->where('branch.branch_id', $BranchID);
        $this->db->from('branch');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $row = $query->row();
            $adminID = $row->fk_admin_id;
            $this->db->select('roles.id as value, roles.name as label');
            $this->db->where('roles.is_active', 1);
            $this->db->or_where('roles.fk_admin_id', $adminID);
            $this->db->from('roles');
            $query = $this->db->get();

            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getBranchDetails($branchID)
    {
        $this->db->select('branch.*');
        $this->db->from('branch');
        $this->db->where('branch_id', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getBranchshort($branchID)
    {
        $this->db->select('branch.branch_name,email,conatct_number');
        $this->db->from('branch');
        $this->db->where('branch_id', $branchID);
        $query = $this->db->get();
        return $query->result_array();
    }

    /**
     * fk_admin_id for a branch, resolved from the master "schools" table
     * (the same table TenantDbSwitcher/CreatorJwt use to resolve
     * schema_name) rather than the tenant DB's local branch/admin tables -
     * those aren't guaranteed to have an "admin" table at all in every
     * tenant schema, whereas master.schools is always authoritative.
     */
    public function getFkAdminIdFromMaster(int $branchID): ?int
    {
        $row = $this->masterdb->select('fk_admin_id')
            ->from('schools')
            ->where('id', $branchID)
            ->limit(1)
            ->get()
            ->row_array();

        return $row && (int) $row['fk_admin_id'] > 0 ? (int) $row['fk_admin_id'] : null;
    }

    /**
     * Product modules (ERP, LMS, OBE, NBA, ANALYTICS) provisioned for a
     * branch, from master "tenant_modules" - tenant_id there is the same
     * id as schools.id / the tenant's branch_id. schema_name, config and
     * last_error are left out on purpose: this is returned to the client
     * at login.
     */
    public function getModules(int $branchID): array
    {
        if ($branchID <= 0) {
            return array();
        }

        return $this->masterdb->select('module, status, version, activated_at')
            ->from('tenant_modules')
            ->where('tenant_id', $branchID)
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }

}
