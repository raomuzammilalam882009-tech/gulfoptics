<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');
require_login();

$data = json_decode(file_get_contents('php://input'), true);
$id = (int)($data['id'] ?? 0);
if (!$id) { http_response_code(422); die(json_encode(['error' => 'Invalid input'])); }

$pdo = get_db();
$stmt = $pdo->prepare('UPDATE orders SET is_returned = 1, return_date = ?, return_time = ? WHERE id = ?');
$stmt->execute([pk_today(), pk_time(), $id]);
echo json_encode(['ok' => true]);
