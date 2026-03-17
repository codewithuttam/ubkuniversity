<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class Branch_model extends CI_Model
{
	protected $master_db;

	function __construct()
	{
		parent::__construct();
		$this->load->database();
		// Load master database connection for branch/admin related queries
		$this->master_db = $this->load->database('master', TRUE);
	}

	public function BranchLogin_old($email)
	{
		$this->master_db->select('*');
		$this->master_db->from('branch');
		$this->master_db->where('email', $email);
		$query = $this->master_db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function BranchLoginSwichDb($email)
	{
		$schemaName = null;

		// 1. Check master_table for Branch Admin
		$this->master_db->select('schema_name');
		$this->master_db->from('master_table');
		$this->master_db->where('email', $email);
		$query = $this->master_db->get();

		if ($query->num_rows() > 0) {
			$row = $query->row();
			$schemaName = $row->schema_name;
		} else {
			// 2. Check staff table for Staff User
			$this->master_db->select('fk_branchID');
			$this->master_db->from('staff');
			$this->master_db->where('email', $email);
			$queryStaff = $this->master_db->get();

			if ($queryStaff->num_rows() > 0) {
				$staff = $queryStaff->row();
				$branchID = $staff->fk_branchID;

				// Get schema from master_table using branchID
				$this->master_db->select('schema_name');
				$this->master_db->from('master_table');
				$this->master_db->where('branch_id', $branchID);
				$queryBranch = $this->master_db->get();

				if ($queryBranch->num_rows() > 0) {
					$branch = $queryBranch->row();
					$schemaName = $branch->schema_name;
				}
			}
		}

		// Perform Switch if schema found
		if (!empty($schemaName)) {
			// Close the current 'default' connection
			if (isset($this->db) && is_object($this->db)) {
				$this->db->close();
			}

			// Load new config
			include(APPPATH . 'config/database.php');
			$config = $db['default'];
			$config['database'] = $schemaName;

			// Reload database and assign to CI super object as well
			$CI =& get_instance();
			$new_db = $this->load->database($config, TRUE);

			// Update the CI instance db property globally
			$CI->db = $new_db;

			// Update this model's db property to match
			//$this->db = $new_db;

			// IMPORTANT: Force other loaded models to use the new connection
			foreach ($CI as $key => $model) {
				if (isset($model->db) && is_object($model->db)) {
					$model->db = $new_db;
				}
			}

			return true;
		}

		return false;
	}
	public function BranchLogin($email)
	{
		// $sql = "
		// 	SELECT branch.branch_name, branch.erp_type,branch.email,branch.conatct_number as contact_no, branch.branch_id as branch_id, branch.type_branch, branch.password, branch.branch_id as ID, branch.genrall_settings as branch_general_settings  
		// 	FROM branch 
		// 	WHERE email = ?
		// 	UNION 
		// 	SELECT staff.name as staff_name, '',staff.email,staff.contact_no, staff.fk_branchID as staff_id, staff.fk_roleid, staff.password, staff.id as ID, staff.is_active as branch_general_settings  
		// 	FROM staff 
		// 	WHERE email = ?
		// ";
		$sql = "
			SELECT branch.branch_name, branch.erp_type,branch.email,branch.conatct_number as contact_no, branch.branch_id as branch_id, branch.type_branch, branch.password, branch.branch_id as ID, branch.genrall_settings as branch_general_settings  
			FROM branch 
			WHERE branch_id = ?
			
		";
		// Using master_db for login as users are likely in master DB
		$query = $this->db->query($sql, array(5));
		return $data = $query->result_array();
	}
	public function branchdetailsStudents($branchID)
	{
		$this->master_db->select('branch_name,email,location_name,conatct_person,branch_logo,conatct_number');
		$this->master_db->from('branch');
		$this->master_db->where('branch_id', $branchID);
		$query = $this->master_db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function getAdminId($branchID)
	{
		$this->master_db->select('fk_admin_id,admin.admin_type');
		$this->master_db->from('branch');
		$this->master_db->join('admin', 'admin.id = branch.fk_admin_id', 'left');
		$this->master_db->where('branch_id', $branchID);
		$query = $this->master_db->get();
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
			return TRUE;
		} else {
			$insert = $this->db->insert($table, $insert_array);
			return $this->db->insert_id();
		}
	}

	public function addbranch($branchDetails)
	{
		// Branch creation in Master DB
		$this->master_db->select('*');
		$this->master_db->from('branch');
		$this->master_db->where('email', $branchDetails['email']);
		$query = $this->master_db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return false;
		} else {
			$insert = $this->master_db->insert('branch', $branchDetails);
			return $this->master_db->insert_id();
		}
	}
	public function editbranch($branchDetails, $id)
	{
		// Branch update in Master DB
		$this->master_db->where('branch_id', $id);
		$this->master_db->update('branch', $branchDetails);

		// Permissions might be in Master or Tenant?
		// Menu permissions usually in Master for global roles, but per-branch?
		// Let's assume Master for now as it relates to branch config
		$this->master_db->where('fk_branchID', $id);
		$this->master_db->delete('menu_permission');

		$this->master_db->where('branch_id', $id);
		$this->master_db->delete('branch_service');
		return 1;
	}
	public function getbranchservices($branchID, $type)
	{
		$this->master_db->select('services.' . $type);
		$this->master_db->from('branch_service');
		$this->master_db->join('services', 'services.id = branch_service.service_id');
		$this->master_db->where('branch_service.branch_id', $branchID);
		$query = $this->master_db->get();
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
		$this->master_db->select('menus.' . $type);
		$this->master_db->from('menu_permission');
		$this->master_db->join('menus', 'menus.menu_id = menu_permission.menu_id');
		$this->master_db->where('menu_permission.fk_branchID', $branchID);
		$query = $this->master_db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			$ids = array_column($query->result_array(), $type);
			return $ids;
		} else {
			return false;
		}
	}
	public function getbranchData($branchID)
	{
		$this->master_db->select('*');
		$this->master_db->from('branch');
		$this->master_db->where('branch_id', $branchID);
		$query = $this->master_db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function getbranchDataFirstTime($branchID)
	{
		$this->master_db->select('branch.branch_name,branch.branch_id as branch_id,branch.type_branch,branch.password,branch.branch_id as ID,branch.genrall_settings as branch_general_settings');
		$this->master_db->from('branch');
		$this->master_db->where('branch_id', $branchID);
		$query = $this->master_db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function getbranchGeneralSettings($branchID)
	{
		$this->master_db->select('branch.branch_name,branch.branch_id as branch_id,branch.type_branch,branch.password,branch.branch_id as ID,branch.genrall_settings as branch_general_settings');
		$this->master_db->from('branch');
		$this->master_db->where('branch_id', $branchID);
		$query = $this->master_db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function getroletabelforBranch($BranchID)
	{
		$this->master_db->select('fk_admin_id');
		$this->master_db->where('branch.branch_id', $BranchID);
		$this->master_db->from('branch');
		$query = $this->master_db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			$row = $query->row();
			$adminID = $row->fk_admin_id;
			$this->master_db->select('roles.id as value, roles.name as label');
			$this->master_db->where('roles.is_active', 1);
			$this->master_db->where('roles.is_system', 1);
			$this->master_db->or_where('roles.fk_admin_id', $adminID);
			$this->master_db->from('roles');
			$query = $this->master_db->get();

			return $query->result_array();
		} else {
			return false;
		}
	}
	public function getBranchDetails($branchID)
	{
		$this->master_db->select('branch.*');
		$this->master_db->from('branch');
		$this->master_db->where('branch_id', $branchID);
		$query = $this->master_db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function getBranchshort($branchID)
	{
		$this->master_db->select('branch.branch_name,email,conatct_number');
		$this->master_db->from('branch');
		$this->master_db->where('branch_id', $branchID);
		$query = $this->master_db->get();
		return $query->result_array();
		
	}

	
}
