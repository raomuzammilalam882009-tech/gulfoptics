<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');
require_login();

$pdo = get_db();
$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
$stmt->execute([$id]);
$order = $stmt->fetch();
if (!$order) { http_response_code(404); die(json_encode(['error' => 'Not found'])); }

// Older orders (saved before the printable-invoice feature existed) won't have a
// token yet — generate one on first view so the invoice link always works.
if (empty($order['public_token'])) {
    $order['public_token'] = bin2hex(random_bytes(16));
    $pdo->prepare('UPDATE orders SET public_token = ? WHERE id = ?')->execute([$order['public_token'], $id]);
}

$total = (float)$order['selling_price'];
$advance = $order['status'] === 'Delivered' ? $total : (float)$order['advance_amount'];
$order['total_amount'] = $total;
$order['advance_amount'] = $advance;
$order['pending_amount'] = max(0, $total - $advance);

echo json_encode($order);
