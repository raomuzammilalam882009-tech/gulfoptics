<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');
require_login();

$pdo = get_db();
$contact = trim($_GET['contact'] ?? '');

if ($contact === '' || strlen($contact) < 4) {
    echo json_encode(['found' => false]);
    exit;
}

$stmt = $pdo->prepare(
    'SELECT id, order_number, order_date, order_time, delivery_date, customer_name, contact_number, email,
            brand, frame_type, frame_model, lens_type, lens_colour, selling_price, advance_amount,
            status, is_returned
     FROM orders WHERE contact_number LIKE ? ORDER BY order_date DESC, id DESC'
);
$stmt->execute([$contact . '%']);
$rows = $stmt->fetchAll();

if (!$rows) {
    echo json_encode(['found' => false]);
    exit;
}

$totalPurchases = count($rows);
$totalSpent = 0.0;
foreach ($rows as $r) {
    if (!$r['is_returned']) $totalSpent += (float)$r['selling_price'];
}

echo json_encode([
    'found' => true,
    'customer_name' => $rows[0]['customer_name'],
    'total_purchases' => $totalPurchases,
    'total_spent' => $totalSpent,
    'last_purchase_date' => $rows[0]['order_date'],
    'invoices' => $rows,
]);
