<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Shared JWT-to-branch/user resolution for the Asset Management
 * controllers, following the same role === 'school' vs staff
 * convention used throughout application/controllers/api/branchapi/Academy.php.
 */
if (!function_exists('resolveAssetBranchID')) {
    function resolveAssetBranchID(array $jwtData): int
    {
        return (int) (($jwtData['role'] ?? '') === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
    }
}

if (!function_exists('resolveAssetUserContext')) {
    function resolveAssetUserContext(array $jwtData): array
    {
        $userType = (($jwtData['role'] ?? '') === 'school') ? 'admin' : 'staff';
        return ['id' => (int) $jwtData['ID'], 'type' => $userType];
    }
}
