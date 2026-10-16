<?php
// Developer CLI script - never reachable over HTTP.
if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}
$url = 'http://localhost:8000/index.php/Test_db_switch';
$schema = 'tenant_db_1';

$opts = [
    'http' => [
        'method' => 'GET',
        'header' => "Cookie: tenant_schema={$schema}\r\n",
    ],
];

$context = stream_context_create($opts);
$response = file_get_contents($url, false, $context);
echo $response;

