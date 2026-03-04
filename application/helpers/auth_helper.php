<?php
  /*
	Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
	© CODE COPY RIGHT: UBK INFOTCH PVT LTD
	® ALL RIGHT RESERVED  
*/
defined('BASEPATH') OR exit('No direct script access allowed');

if (!function_exists('checkAuthBranchStaff')) {
    function checkAuthBranchStaff()
    {
        $CI =& get_instance();
        $CI->load->library('objOfJwt');

        $headers = $CI->input->request_headers();

        if (!isset($headers['Authorization'])) {
            show_error('Authorization header missing', 401);
        }

        try {
            $jwtData = $CI->objOfJwt->DecodeToken($headers['Authorization']);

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