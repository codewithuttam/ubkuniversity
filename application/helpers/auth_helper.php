<?php
  /*
	Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
	© CODE COPY RIGHT: UBK INFOTCH PVT LTD
	® ALL RIGHT RESERVED
*/
if (!defined('BASEPATH')) {
   exit('No direct script access allowed');
}

if (!function_exists('checkAuthBranchStaff')) {
    function checkAuthBranchStaff()
    {
        $ci = & get_instance();
        $ci->load->helper('jwt_auth');

        if (jwt_get_authorization_header() === null) {
            show_error('Authorization header missing', 401);
        }

        try {
            $jwtData = jwt_validate_token(null, array('branchID', 'role'));

            if ($jwtData['role'] == 'school') {
                return [
                    'jwtData'  => $jwtData,
                    'staffID'  => '',
                    'branchID' => $jwtData['ID']
                ];
            } else {
                return [
                    'jwtData'  => $jwtData,
                    'staffID'  => $jwtData['ID'],
                    'branchID' => $jwtData['branchID']
                ];
            }
        } catch (Exception $e) {
            show_error('Unauthorized: ' . $e->getMessage(), 401);
        }
    }
}
