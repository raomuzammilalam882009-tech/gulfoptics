<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');
require_login();

$data = json_decode(file_get_contents('php://input'), true);
$current = $data['current_password'] ?? '';
$new = trim($data['new_password'] ?? '');

if ($current !== get_app_password()) {
    http_response_code(422);
    die(json_encode(['error' => 'Current password is incorrect']));
}
if (strlen($new) < 4) {
    http_response_code(422);
    die(json_encode(['error' => 'New password must be at least 4 characters']));
}

set_app_password($new);
echo json_encode(['ok' => true]);
