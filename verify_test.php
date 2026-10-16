<?php
// Developer CLI script - never reachable over HTTP.
if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}
// Token from generate_token.php output (or generated fresh)
$token = trim(shell_exec('php generate_token.php')); 

$url = 'http://localhost:8000/index.php/Test_db_switch';

$opts = [
    'http' => [
        'method' => 'GET',
        'header' => "Authorization: $token\r\n"
    ]
];

$context = stream_context_create($opts);

echo "Testing with Token...\n";
$response = file_get_contents($url, false, $context);
echo "Response: " . $response . "\n\n";

echo "Testing without Token...\n";
$response_no_token = file_get_contents($url);
echo "Response: " . $response_no_token . "\n";
?>
