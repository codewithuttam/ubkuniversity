<?php
// Developer CLI script - never reachable over HTTP.
if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}
define('BASEPATH', 'system/');
define('APPPATH', 'application/');
define('ENVIRONMENT', 'development');

require_once 'application/libraries/CreatorJwt.php';

try {
    $jwt = new CreatorJwt();
    $tokenData = array(
        'branchID' => 1,
        'role' => 'school',
        'uniqueId' => 'test@branch.com',
        'timeStamp' => date('Y-m-d H:i:s')
    );

    $token = $jwt->GenerateToken($tokenData);
    echo 'Bearer ' . $token;
} catch (Exception $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    fwrite(STDERR, 'Set JWT_KEY (or JWT_KEY_FILE) in your environment, then run again.' . PHP_EOL);
    exit(1);
}
