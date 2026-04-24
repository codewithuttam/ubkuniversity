<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class Admin_model extends CI_Model
{
    function __construct()
    {
        $this->load->database();
        parent::__construct();
    }
    //<<=============================USER=============================>>
    public function servicedropdown()
    {
        $this->db->select('id as value, service_name as label');
        $this->db->from('services');
        $this->db->order_by('id', 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result > 0){
            return $query->result_array();
        }else
        {
            return false;
        }
    }
    public function getbranchDropdown($id)
    {
        $this->db->select('branch_id as value, branch_name as label');
        $this->db->from('branch');
        $this->db->where('fk_admin_id', $id);
        $this->db->order_by('branch_id', 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result > 0){
            return $query->result_array();
        }else
        {
            return false;
        }
    }

    public function  getAdminPermissionMenu($adminID, $roleID)
    {
        $this->db->select('admin_permission.menu_id,menus.name');
        $this->db->from('admin_permission');
            $this->db->join('menus', 'menus.menu_id = admin_permission.menu_id','left');
        $this->db->where('admin_permission.fk_admin_id', $adminID);
        $query = $this->db->get();
        if ($query->num_rows() > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getmenu($adminID, $roleID)
    {
        $this->db->select('menus.*,menu_permission.id as permissionID, IFNULL(CASE WHEN menu_permission.menu_id IS NOT NULL THEN "yes" ELSE "no" END, "no") AS permission_key');
        $this->db->from('admin_permission');
        $this->db->join('menus', 'menus.menu_id = admin_permission.menu_id', 'left');
        $this->db->join('menu_permission', 'menus.menu_id = menu_permission.menu_id', 'left');
        $this->db->where('admin_permission.fk_admin_id', $adminID);
        $this->db->where('menu_permission.fk_admin_id', $adminID);
        $this->db->where('menu_permission.fk_role_id', $roleID);
        $this->db->where('menus.status', 'Active');
        $this->db->order_by('menus.menu_id', 'ASC');
        $query = $this->db->get();

        if ($query->num_rows() > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getAdminMenu($adminID)
    {
        $this->db->distinct();
        $this->db->select('menus.menu_id  as value ,menus.name as label');
        $this->db->from('admin_permission');
        $this->db->join('menus', 'menus.menu_id = admin_permission.menu_id', 'left');
        $this->db->where('admin_permission.fk_admin_id', $adminID);
        $this->db->where('menus.status', 'Active');
        $this->db->order_by('menus.menu_id', 'ASC');
        $this->db->group_by(array('menus.menu_id', 'menus.name'));
        $query = $this->db->get();;
        if ($query->num_rows() > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getSubmenubyMenuidExisting($admin_id,$menu_id,$roleID)
    {
        $this->db->distinct();
        $this->db->select('submenu.name, submenu.submenu_id,submenu_permission.add_permission, submenu_permission.view_permission,submenu_permission.update_permission,submenu_permission.delete_permission,menus.menu_id as parent_id');
        $this->db->from('submenu');
        $this->db->join('submenu_permission', 'submenu_permission.sub_menu_id = submenu.submenu_id');
        $this->db->join('menus', 'menus.menu_id = submenu.parent_id');
        $this->db->join('menu_permission', 'menus.menu_id = menu_permission.menu_id');
        $this->db->where('menu_permission.fk_admin_id', $admin_id);
        $this->db->where('submenu_permission.fk_admin_id', $admin_id);
        $this->db->where('submenu_permission.fk_role_id', $roleID);
        $this->db->where('menus.menu_id', $menu_id);
        $this->db->where('submenu.status', 'Active');
        $this->db->group_by(array('submenu.submenu_id', 'submenu.name', 'submenu_permission.add_permission', 'submenu_permission.view_permission', 'submenu_permission.update_permission', 'submenu_permission.delete_permission', 'menus.menu_id'));
        $this->db->order_by('submenu.submenu_id', 'ASC');
        $query = $this->db->get();
        if ($query->num_rows() > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getSubmenubyMenuidExistingBranch($admin_id,$menu_id,$roleID)
    {
        $this->db->distinct();
        $this->db->select('*,submenu.name as submenu_name,submenu.icons');
        $this->db->from('submenu');
        $this->db->join('submenu_permission', 'submenu_permission.sub_menu_id = submenu.submenu_id');
        $this->db->join('menus', 'menus.menu_id = submenu.parent_id');
        $this->db->join('menu_permission', 'menus.menu_id = menu_permission.menu_id');
    //    $this->db->where('menu_permission.fk_admin_id', $admin_id);
    //    $this->db->where('submenu_permission.fk_admin_id', $admin_id);
        $this->db->where('submenu_permission.fk_role_id', $roleID);
        $this->db->where('menus.menu_id', $menu_id);
        $this->db->where('submenu.status', 'Active');
        $this->db->group_by('submenu.submenu_id');
        $this->db->order_by('submenu.submenu_id', 'ASC');
        $query = $this->db->get();
        if ($query->num_rows() > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getSubmenubyId($menu_id,$sub_ids)
    {
        $this->db->select('*');
        $this->db->from('submenu');
        $this->db->where('submenu.status', 'Active');
        $this->db->where_not_in('submenu.submenu_id ', $sub_ids);
        $this->db->where('submenu.parent_id ', $menu_id);
        $this->db->order_by('submenu.submenu_id', 'ASC');
        $query = $this->db->get();
        if ($query->num_rows() > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function adminLogin($email)
    {
        $this->db->select('*');
        $this->db->from ('admin');
        $this->db->where('email_id',$email);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return $query->result_array();
        }
        else{ 
            return false;
        }
    }
    public function getbranchDetails($id, $perPage, $offset)
    {
        $this->db->select('branch.*,branch.branch_id as id');
        $this->db->where('fk_admin_id',$id);
        //$this->db->where('status',"Active");
        $this->db->from("branch");
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function totalActiveStudentsByBranchIds($branchIds)
    {
        $this->db->select("DISTINCT COUNT(student_id) as total");
        $this->db->from('student_session');
        $this->db->join('students', 'students.id = student_session.student_id');
        $this->db->where('students.is_active', 'yes');
        $this->db->where_in('fk_createdby', $branchIds);
        $query = $this->db->get();
        $result = $query->row();

        return $result->total ? $result->total : 0;
    }
}
