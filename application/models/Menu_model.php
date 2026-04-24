<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class Menu_model extends CI_Model
{
    function __construct()
    {
        $this->load->database();
        parent::__construct();
    }
    public function getMenuList($branchID)
    {
       $this->db->select('menus.*,menus.name as menu_name');
        $this->db->from('menu_permission');
        $this->db->join('menus','menus.menu_id = menu_permission.menu_id');
        $this->db->where('menu_permission.fk_branchID', $branchID);
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        return $result = $query->result_array();
        

    
    }
    // public function getAdminPermissionMenu($branchID)
    // {
    //    $this->db->select('menus.*,menus.name as menu_name');
    //     $this->db->from('menu_permission');
    //     $this->db->join('menus','menus.menu_id = menu_permission.menu_id');
    //     $this->db->where('menu_permission.fk_branchID', $branchID);
    //     $query = $this->db->get();
    //     return $result = $query->result_array();
    // }
      public function  getAdminPermissionMenu($fk_branchID, $roleID)
        {
                $this->db->select('menus.*,menus.name as menu_name');
                $this->db->from('admin_permission');
                $this->db->join('menus', 'menus.menu_id = admin_permission.menu_id','left');
                $this->db->join('menu_permission','menu_permission.menu_id =menus.menu_id');
                $this->db->where('menu_permission.fk_role_id', $roleID);
                $this->db->where('menu_permission.fk_branchID', $fk_branchID);;
                $query = $this->db->get();
                if ($query->num_rows() > 0) {
                return $query->result_array();
                } else {
                    return false;
                }
        }
    
    // public function getMenuList()
    // {
    //     $this->db->select('menus.*,menus.name as menu_name');
    //     $this->db->from ('menus');
    //     $query = $this->db->get();
    //     return $query->result_array();

    
    // }
    public function getSubmenulist($menu_id)
    {
        $this->db->select('*,submenu.name as submenu_name');
        $this->db->from ('submenu');
        $this->db->where('parent_id',$menu_id);
        $query = $this->db->get();
          $rows = $query->num_rows();
        if($rows > 0){
            return  $query->result_array();
        }else
        {
           return false;
        }
    }
      public function permissiondroupDown($fk_admin)
    {
        $this->db->select('menu_id as value, menus.name as label');
       // $this->db->or_where('roles.is_system',1);
      //  $this->db->where('roles.fk_admin_id',$fk_admin);
        $this->db->from ('menus');
        $query = $this->db->get();
        return $query->result_array();

    
    }
    public function getroleforAdmin($adminID)
    {
        $this->db->select('roles.id as value, roles.name as label');
        $this->db->where('roles.is_active',1);
        $this->db->where('roles.is_system', 1);
        $this->db->or_where('roles.fk_admin_id',$adminID);
        $this->db->from ('roles');
        $query = $this->db->get();
        return $query->result_array();
    }

    public function getroletabelforAdmin($adminID)
    {
        $this->db->select('roles.id,roles.name,roles.is_active');
        $this->db->where('roles.fk_admin_id',$adminID);
        $this->db->from ('roles');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function addpermission($adminID, $roleID)
    {
        $this->db->select('id');
        $this->db->where('fk_admin_id', $adminID);
        $this->db->where('fk_role_id', $roleID);
        $this->db->from('menu_permission');
        $query = $this->db->get();
        $permissionIds = array();
        if ($query->num_rows() > 0) {
            foreach ($query->result() as $row) {
                $permissionIds[] = $row->id;
            }
            $this->db->where_in('fk_menu_permission_id', $permissionIds);
            $this->db->delete('submenu_permission');

            $this->db->where_in('id', $permissionIds);
            $this->db->delete('menu_permission');

            return true;
        } else {
            return true;
        }
    }
    public function getmenupermission($roleID,$adminID)
    {
        $this->db->select('id,menu_id');
        $this->db->where('fk_admin_id', $adminID);
        $this->db->where('fk_role_id', $roleID);
        $this->db->from('menu_permission');
        $query = $this->db->get();

        if ($query->num_rows() > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getSubmenu($permission_id)
    {
        $this->db->select('sub_menu_id,add_permission,update_permission,delete_permission,view_permission');
        $this->db->where('fk_menu_permission_id', $permission_id);
        $this->db->from('submenu_permission');
        $query = $this->db->get();

        if ($query->num_rows() > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function addRole($role,$id)
    {
        $name = $role['name'];
        $this->db->select('*');
        $this->db->where('name', $name);
        $this->db->where('fk_admin_id', $id);
        $this->db->from('roles');
        $query = $this->db->get();

        if ($query->num_rows() > 0) {
            return false;
        } else {
            $this->db->insert('roles', $role);
            return $this->db->insert_id();
        }
    }
}
