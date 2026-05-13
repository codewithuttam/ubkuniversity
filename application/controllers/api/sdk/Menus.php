<?php
require_once APPPATH . '/libraries/CreatorJwt.php';
class Menus extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('MenuModel');
    }
    public function index()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $menu_data =  $this->MenuModel->getMenuList($branchID);
                foreach ($menu_data as $menu_key => $menu) {
                    if ($sub_menu_data = $this->MenuModel->getSubmenulist($menu['menu_id'])) {
                        $menu_data[$menu_key]['sub_menu'] = $sub_menu_data;
                    }
                }
                $this->response(200, 'Success', $menu_data);
    
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

}
