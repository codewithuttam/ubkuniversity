<?php
defined('BASEPATH') || exit('No direct script access allowed');

class BranchAuthService
{
    private $ci;
    private $jwt;

    public function __construct()
    {
        $this->ci =& get_instance();
        require_once APPPATH . '/libraries/CreatorJwt.php';
        $this->jwt = new CreatorJwt();
        $this->ci->load->model('BranchModel');
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('MenuModel');
        $this->ci->load->model('AdminModel');
        $this->ci->load->library('InstitutionProfileService');
    }

    public function loginNow(string $email, ?string $schemaName = null): array
    {
        $data = $this->ci->BranchModel->BranchLogin($email);
        if (!$data || !isset($data[0]) || !is_array($data[0])) {
            return array(
                'Status' => 'Failed',
                'data' => array(),
                'msg' => 'User not found',
            );
        }
        $branchId = isset($data[0]['branch_id']) ? (int) $data[0]['branch_id'] : 0;
        $receiptInfo = $branchId > 0
            ? $this->ci->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchId))
            : array();

        if (array_key_exists('password', $data[0])) {
            unset($data[0]['password']);
        }

        $generalSettings = $branchId > 0 ? $this->ci->BranchModel->genral_settings($branchId) : array();
        $boardName = array();
        if (isset($generalSettings[0]['affliated_board_id'])) {
            $boardName = $this->ci->CommonModel->fetch_all_table_new(
                'affliated_boards',
                array('id' => $generalSettings[0]['affliated_board_id'])
            );
        }
        if (isset($generalSettings[0]) && is_array($generalSettings[0])) {
            $generalSettings[0]['board_name'] = isset($boardName[0]['name']) ? $boardName[0]['name'] : null;
        }

        $activeSessionData = $branchId > 0 ? $this->ci->BranchModel->active_session($branchId) : array();
        $academySession = $branchId > 0 ? $this->ci->BranchModel->active_academy_session($branchId) : array();

        $typeBranch = isset($data[0]['type_branch']) ? (string) $data[0]['type_branch'] : '';
        if ($typeBranch === 'single_branch') {
            $id = $branchId;
            $role = 'school';
        } else {
            $id = isset($data[0]['ID']) ? (int) $data[0]['ID'] : 0;
            $role = 'staff';
        }

        $tokenData = array(
            'ID' => $id,
            'branchID' => $branchId,
            'session' => $branchId,
            'uniqueId' => $email,
            'role' => $role,
            'active_session' => isset($activeSessionData[0]['session_id']) ? $activeSessionData[0]['session_id'] : null,
            'timeStamp' => date('Y-m-d h:i:s'),
            'schema_name' => $schemaName,
        );

        if (isset($academySession[0]['name'])) {
            $data[0]['active_session_title'] = $academySession[0]['name'];
        }

        $jwtToken = $this->jwt->GenerateToken($tokenData, true);

        $menuData = array();
        if ($typeBranch === 'single_branch') {
            $menuData = $this->ci->MenuModel->getMenuList($branchId);
            if (is_array($menuData)) {
                foreach ($menuData as $menuKey => $menu) {
                    if (!isset($menu['menu_id'])) {
                        continue;
                    }
                    $subMenuData = $this->ci->MenuModel->getSubmenulist($menu['menu_id']);
                    if ($subMenuData) {
                        $menuData[$menuKey]['sub_menu'] = $subMenuData;
                    }
                }
            } else {
                $menuData = array();
            }
        } else {
            $menuData = $this->ci->MenuModel->getAdminPermissionMenu($branchId, $typeBranch);
            if (is_array($menuData)) {
                foreach ($menuData as $menuKey => $menu) {
                    if (!isset($menu['menu_id'])) {
                        continue;
                    }
                    $submenuData = $this->ci->AdminModel->getSubmenubyMenuidExistingBranch($menu['menu_id'], $typeBranch);
                    if ($submenuData) {
                        $menuData[$menuKey]['sub_menu'] = $submenuData;
                    }
                }
            } else {
                $menuData = array();
            }
        }
        return array(
            'Status' => 'Success',
            'data' => $data,
            'authToken' => $jwtToken['access_token'],
            'refreshToken' => $jwtToken['refresh_token'],
            'expires_in' => $jwtToken['expires_in'],
            'Module' => $this->ci->BranchModel->getModules($branchId),
            'menu_permission' => $menuData,
            'genrall_settings' => $generalSettings,
            'receipt_info' => $receiptInfo,
            'academy_session' => $academySession,
            'institution' => $this->ci->institutionprofileservice->profileFor($branchId),
            'msg' => 'Login Successful',
        );
    }
}

