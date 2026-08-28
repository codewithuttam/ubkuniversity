<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Shared JWT-to-branch/user resolution for the Hostel Management
 * controllers, following the same role === 'school' vs staff
 * convention used by asset_helper.php and application/controllers/api/branchapi/Academy.php.
 */
if (!function_exists('resolveHostelBranchID')) {
    function resolveHostelBranchID(array $jwtData): int
    {
        return (int) (($jwtData['role'] ?? '') === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
    }
}

if (!function_exists('resolveHostelUserContext')) {
    function resolveHostelUserContext(array $jwtData): array
    {
        $userType = (($jwtData['role'] ?? '') === 'school') ? 'admin' : 'staff';
        return ['id' => (int) $jwtData['ID'], 'type' => $userType];
    }
}
