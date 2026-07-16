<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok'=>false,'message'=>'POST only']); exit; }

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) { http_response_code(400); echo json_encode(['ok'=>false,'message'=>'Invalid JSON']); exit; }

$required = ['firstName','lastName','email','phone'];
foreach ($required as $f) {
    if (empty($input[$f]) || !is_string($input[$f]) || trim($input[$f]) === '') {
        http_response_code(400);
        echo json_encode(['ok'=>false,'message'=>'Please fill in your name, email, and phone.']);
        exit;
    }
}

$wp_endpoint = 'https://dashstp.sigmataxpro.com/wp-json/sigma/v1/submit-lead';

$body = json_encode([
    'firstName'  => trim($input['firstName']),
    'lastName'   => trim($input['lastName']),
    'company'    => trim($input['company'] ?? ''),
    'email'      => trim($input['email']),
    'phone'      => trim($input['phone']),
]);

$ch = curl_init($wp_endpoint);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $body,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
]);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($response === false) {
    http_response_code(502);
    echo json_encode(['ok'=>false,'message'=>'Could not reach the submission server.']);
    exit;
}

/* Strip any HTML injected by WP plugins (GTM, etc.) before the JSON. */
$brace = strrpos($response, '{');
$json  = $brace !== false ? json_decode(substr($response, $brace), true) : null;

if (!$json) {
    http_response_code(502);
    echo json_encode(['ok'=>false,'message'=>'Invalid response from submission server.']);
    exit;
}

$out = [
    'ok'       => !empty($json['ok']),
    'duplicate'=> !empty($json['duplicate']),
    'entry_id' => isset($json['entry_id']) ? (int) $json['entry_id'] : 0,
];
if (!empty($json['message'])) {
    $out['message'] = $json['message'];
}

http_response_code($http_code);
echo json_encode($out);
