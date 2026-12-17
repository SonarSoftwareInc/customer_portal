<?php

/*
 * Router script of the fake PayPal REST API: see FakePayPal.php, which starts it
 * with PHP's built-in web server. Not a test, and never loaded by the portal.
 *
 * It records every request in requests.jsonl and answers from responses.json,
 * both in the directory named by PAYMENTS_FAKE_PAYPAL_DIR.
 */

$directory = getenv('PAYMENTS_FAKE_PAYPAL_DIR');
$method = strtoupper($_SERVER['REQUEST_METHOD']);
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

header('Content-Type: application/json');

if ($path === '/__health') {
    echo json_encode(['ok' => true]);

    return;
}

$rawBody = (string) file_get_contents('php://input');
$headers = array_change_key_case(getallheaders(), CASE_LOWER);

file_put_contents($directory.'/requests.jsonl', json_encode([
    'method' => $method,
    'path' => $path,
    'authorization' => $headers['authorization'] ?? null,
    'body' => json_decode($rawBody, true) ?? $rawBody,
])."\n", FILE_APPEND | LOCK_EX);

$responses = json_decode((string) @file_get_contents($directory.'/responses.json'), true) ?: [];
$response = $responses[$method.' '.$path] ?? [
    'status' => 404,
    'body' => ['name' => 'RESOURCE_NOT_FOUND', 'message' => "The fake PayPal API has no response for $method $path."],
];

http_response_code($response['status']);
echo json_encode($response['body']);
