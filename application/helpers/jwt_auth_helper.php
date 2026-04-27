<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

if (!function_exists('jwt_get_authorization_header')) {
    function jwt_get_authorization_header()
    {
        $CI =& get_instance();
        $headers = $CI->input->request_headers();

        foreach ($headers as $key => $value) {
            if (strtolower($key) === 'authorization') {
                return $value;
            }
        }

        return null;
    }
}

if (!function_exists('jwt_get_bearer_token')) {
    function jwt_get_bearer_token()
    {
        $CI =& get_instance();
        $CI->load->library('CreatorJwt');

        $authorizationHeader = jwt_get_authorization_header();
        if ($authorizationHeader === null) {
            return null;
        }

        return $CI->creatorjwt->extractToken($authorizationHeader);
    }
}

if (!function_exists('jwt_validate_token')) {
    function jwt_validate_token($token = null, $requiredClaims = array())
    {
        $CI =& get_instance();
        $CI->load->library('CreatorJwt');

        if ($token === null) {
            $token = jwt_get_authorization_header();
        }

        //echo $token;exit;
        $payload = $CI->creatorjwt->DecodeToken($token);
       


        foreach ($requiredClaims as $claim) {
            if (!array_key_exists($claim, $payload) || $payload[$claim] === '' || $payload[$claim] === null) {
                throw new UnexpectedValueException('Missing required claim: ' . $claim);
            }
        }

        //print_r( $payload);exit;
        return $payload;
    }
}
