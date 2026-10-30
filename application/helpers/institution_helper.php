<?php
defined('BASEPATH') || exit('No direct script access allowed');

/*
| Server-side words for PDFs, Excel headers and messages, by the current
| institution's type. Load with $this->load->helper('institution').
|
|   institution_term($branchID, 'class')        // "Class" / "Branch"
|   institution_term($branchID, 'class', true)  // "Classes" / "Branches"
|   institution_feature($branchID, 'show_school_only_fields')  // "yes" / "no"
*/

if (!function_exists('institution_profile_service')) {
    function institution_profile_service(): InstitutionProfileService
    {
        $ci =& get_instance();
        if (!isset($ci->institutionprofileservice)) {
            $ci->load->library('InstitutionProfileService');
        }

        return $ci->institutionprofileservice;
    }
}

if (!function_exists('institution_term')) {
    function institution_term(int $branchId, string $key, bool $plural = false): string
    {
        return institution_profile_service()->term($branchId, $key, $plural);
    }
}

if (!function_exists('institution_feature')) {
    function institution_feature(int $branchId, string $key): ?string
    {
        return institution_profile_service()->feature($branchId, $key);
    }
}
