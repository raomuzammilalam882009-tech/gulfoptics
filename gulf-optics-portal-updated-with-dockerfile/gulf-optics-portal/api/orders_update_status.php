<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');
require_login();

$data = json_decode(file_get_contents('php://input'), true);
$id = (int)($data['id'] ?? 0);
$status = $data['status'] ?? '';
if (!$id || !in_array($status, ['Pending','Delivered'])) {
    http_response_code(422);
    die(json_encode(['error' => 'Invalid input']));
}
$pdo = get_db();
if ($status === 'Delivered') {
    // Delivered = full payment collected.
    $stmt = $pdo->prepare('UPDATE orders SET status = ?, advance_amount = selling_price WHERE id = ?');
} else {
    $stmt = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?');
}
$stmt->execute([$status, $id]);
echo json_encode(['ok' => true]);
