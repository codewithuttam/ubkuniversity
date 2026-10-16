<?php
// Developer CLI script - never reachable over HTTP.
if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}
// Test Demo Login
$url = 'http://localhost:8000/index.php/api/Branch/DemoLogin';
$data = ['email' => 'test@branch.com'];

$options = [
    'http' => [
        'header'  => "Content-type: application/json\r\n",
        'method'  => 'POST',
        'content' => json_encode($data)
    ]
];
$context  = stream_context_create($options);
$result = file_get_contents($url, false, $context);

echo "Demo Login Response:\n";
echo $result . "\n\n";

// Decode to get token
$response = json_decode($result, true);
if (isset($response['authToken'])) {
    echo "Got Token: " . substr($response['authToken'], 0, 50) . "...\n";
} else {
    echo "Failed to get token.\n";
}
?>
