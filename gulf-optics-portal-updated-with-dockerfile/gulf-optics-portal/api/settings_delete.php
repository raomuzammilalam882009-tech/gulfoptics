<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');
require_login();

$data = json_decode(file_get_contents('php://input'), true);
$id = (int)($data['id'] ?? 0);
if (!$id) { http_response_code(422); die(json_encode(['error' => 'Invalid input'])); }

// Soft delete only: existing orders keep their stored text value either way,
// this just hides the option from future new-order dropdowns.
$pdo = get_db();
$stmt = $pdo->prepare('UPDATE list_items SET is_active = 0 WHERE id = ?');
$stmt->execute([$id]);
echo json_encode(['ok' => true]);
