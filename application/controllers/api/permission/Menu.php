<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
    require_once APPPATH . '/libraries/CreatorJwt.php';
    class Menu extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('CommonModel');
            $this->load->helper('main_helper');
            $this->load->model('MenuModel');
        }
       public function index()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' =>BAD_REQUEST));
                die;
            } else {
                $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $id = $jwtData['ID'];
                    if($jwtData['role'] == 'superadmin')
                        {
                             http_response_code('200');
                            $arr=  $this->MenuModel->permissiondroupDown($id);
                        }else{
                                http_response_code(401);
                                $arr = array('Status' => "failed", 'msg'=>TRY_TO_UNAUTHORIZED_ACCESS);
                        }
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                    return;
                }
                echo json_encode($arr);
                return;
            }
             
        }
           public function addroles()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                return;
            } else {
                $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $id = $jwtData['ID'];
                    if($jwtData['role'] == 'admin')
                    {
                        $role=array(
                            'name'=>$this->input->post('name'),
                            'is_system'=>0,
                            'fk_admin_id'=>$id,
                            'is_active'=> 1
                        );
                        if($this->MenuModel->addRole($role,$id))
                        {
                            http_response_code(200);
                            $arr = array('Status' => "Success", 'data' =>$role);
                            echo json_encode($arr);
                            return;
                        }else{
                            http_response_code(400);
                            $arr = array('Status' => "failed", 'data' =>[],'msg'=>'This role is already exist');
                        }

                    }else{
                            http_response_code(401);
                            $arr = array('Status' => "failed", 'msg'=>TRY_TO_UNAUTHORIZED_ACCESS);
                    }
                    echo json_encode($arr);
                    return;
                    
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                    return;
                }
            }
        }
        public function editroles()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                return;
            } else {
                $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $id = $jwtData['ID'];
                    if($jwtData['role'] == 'admin')
                    {
                        $set_array=array(
                            'name'=>$this->input->post('name'),
                            'is_active' => $this->input->post('status')
                        );
                        if ($data = $this->CommonModel->data_update('roles', $set_array, array('id' => $this->input->post('role_id')))) 
                        {
                            http_response_code(200);
                            $arr = array('Status' => "Success", 'data' =>[$set_array]);
                            echo json_encode($arr);
                            return;
                        }else{
                            http_response_code(400);
                            $arr = array('Status' => "failed", 'data' =>[],'msg'=>'This role is already exist');
                        }

                    }else{
                            http_response_code(401);
                            $arr = array('Status' => "failed", 'msg'=>TRY_TO_UNAUTHORIZED_ACCESS);
                    }
                    echo json_encode($arr);
                    return;
                    
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                    return;
                }
            }
        }

        public function rolestableList()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                return;
            } else {
                $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $adminID = $jwtData['ID'];
                    if($jwtData['role'] == 'admin')
                    {
                        if ($data = $this->MenuModel->getroletabelforAdmin($adminID)) {
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => $data);
                            echo json_encode($arr);
                            return;
                        } else {
                            http_response_code('400');
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                        }
                    }else{
                        http_response_code(401);
                        $arr = array('Status' => "failed", 'msg'=>TRY_TO_UNAUTHORIZED_ACCESS);
                    }
                    echo json_encode($arr);
                    return;
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                    return;
                }
            }
        }
        public function getroleDropDown()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                return;
            } else {
                $header = $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $adminID = $jwtData['ID'];
                    if ($data = $this->MenuModel->getroleforAdmin($adminID)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $data);
                        echo json_encode($arr);
                        return;
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    return;
                }
                echo json_encode($arr);
                return;
            }
        }
        public function  addBranchPermission()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                return;
            } else {
                $header = $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $adminID = $jwtData['ID'];
                    if($jwtData['role'] == 'admin')
                        {
                            $params = $this->input->post();
                            if(!empty($params)){
                                $roleID = $params['role_id'];
                                $success = false;
                                $check = $this->MenuModel->addpermission($adminID,$roleID);
                                if(!empty($params['permission']))
                                {
                                    foreach($params['permission'] as $value)
                                    {
                                        $menuID = $value['menu_id'];
                                        $menu_permission = array(
                                            'fk_role_id' => $roleID,
                                            'menu_id' => $menuID,
                                            'fk_admin_id' => $adminID
                                            
                                        );
                                        if($fk_menuID = $this->CommonModel->data_insert('menu_permission',$menu_permission))
                                        {
                                            foreach($value['submenu'] as $kye => $val)
                                            {
                                               $submenuID = $val['submenu_id'];
                                               $add_permission=0;
                                               $update_permission=0;
                                               $delete_permission=0;
                                               $view_permission=0;
                                                if (array_key_exists('add',$val)){
                                                    $add_permission=1;
                                                }
                                                if (array_key_exists('edit',$val)){
                                                    $update_permission=1;
                                                }
                                                if (array_key_exists('delete',$val)){
                                                    $delete_permission=1;
                                                }
                                                if (array_key_exists('view',$val)){
                                                    $view_permission=1;
                                                }
                                                $submenu_permission = array(
                                                    'fk_menu_permission_id' => $fk_menuID,
                                                    'fk_admin_id' => $adminID,
                                                    'fk_role_id' => $roleID,
                                                    'sub_menu_id' => $submenuID,
                                                    'add_permission' => $add_permission,
                                                    'update_permission' => $update_permission,
                                                    'delete_permission' => $delete_permission,
                                                    'view_permission' => $view_permission,
                                                );
                                                if($this->CommonModel->data_insert('submenu_permission',$submenu_permission))
                                                {
                                                    $success = true;
                                                }
                                            }
                                        }
                                    }
                                }else{
                                    http_response_code(500);
                                    $arr = array('Status' => "failed", 'msg'=>'please enter all required field');
                                }
                                if($success)
                                {
                                    http_response_code(200);
                                    $arr = array('Status' => "Success", 'data' =>[$params]);
                                    echo json_encode($arr);
                                    return;
                                }else{
                                    http_response_code(400);
                                    $arr = array('Status' => "failed", 'data' =>[]);
                                }
                            }else{
                                http_response_code(500);
                                $arr = array('Status' => "failed", 'msg'=>'please enter all required field');
                            }
                        }else{
                                http_response_code(401);
                                $arr = array('Status' => "failed", 'msg'=>'Try To unauthorized Access');
                        }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    return;
                }
                echo json_encode($arr);
                return;
            }
        }
        public function getbranchPermissionData()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                return;
            } else {
                $header = $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $adminID = $jwtData['ID'];
                    if($jwtData['role'] == 'admin')
                    {
                        $roleID = $this->input->get('role_id');
                        if ($data = $this->MenuModel->getmenupermission($roleID,$adminID)) {
                            foreach ($data as &$permission) {
                                $permission['submenu'] = array();
                                if ($feesdata = $this->MenuModel->getSubmenu($permission['id'])) {
                                    foreach ($feesdata as $fee) {
                                        $permission['submenu'][] = $fee;
                                    }
                                }
                            }
                            $arr = array('Status' => "Success", 'data' => $data);
                            echo json_encode($arr);
                            return;
                        } else {
                            http_response_code(400);
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                        }
                    }else{
                            http_response_code(401);
                            $arr = array('Status' => "failed", 'msg'=>'Try To unauthorized Access');
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    return;
                }
                echo json_encode($arr);
                return;
            }
        }
    }

