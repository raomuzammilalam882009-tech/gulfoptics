<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');
require_login();

$pdo = get_db();
$status = $_GET['status'] ?? 'all';
$search = trim($_GET['search'] ?? '');

$where = [];
$params = [];

if ($status === 'Pending' || $status === 'Delivered') {
    $where[] = 'status = ?';
    $params[] = $status;
}

if ($search !== '') {
    $where[] = '(order_number LIKE ? OR customer_name LIKE ? OR contact_number LIKE ? OR email LIKE ?)';
    $like = "%$search%";
    array_push($params, $like, $like, $like, $like);
}

$sql = "SELECT id, order_number, group_id, group_count, customer_name, contact_number, email, order_date, order_time, delivery_date,
        brand, frame_type, frame_model, lens_type, lens_colour, product_quality,
        selling_price, advance_amount,
        status, is_returned, return_date, return_time, public_token
        FROM orders";
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= ' ORDER BY order_date DESC, order_time DESC, id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();
foreach ($rows as &$r) {
    $total = (float)$r['selling_price'];
    $advance = $r['status'] === 'Delivered' ? $total : (float)$r['advance_amount'];
    $r['total_amount'] = $total;
    $r['advance_amount'] = $advance;
    $r['pending_amount'] = max(0, $total - $advance);
}
echo json_encode($rows);
