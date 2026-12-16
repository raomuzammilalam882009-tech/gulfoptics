<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');
require_login();

$pdo = get_db();
$category = $_GET['category'] ?? '';
$activeOnly = ($_GET['active_only'] ?? '1') === '1';

if ($category !== '') {
    if (!array_key_exists($category, LIST_CATEGORIES)) {
        http_response_code(422);
        die(json_encode(['error' => 'Unknown category']));
    }
    $sql = 'SELECT id, category, name, is_active, sort_order FROM list_items WHERE category = ?';
    if ($activeOnly) $sql .= ' AND is_active = 1';
    $sql .= ' ORDER BY sort_order, name';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$category]);
    echo json_encode($stmt->fetchAll());
    exit;
}

// No category given: return everything, grouped.
$stmt = $pdo->query('SELECT id, category, name, is_active, sort_order FROM list_items ORDER BY category, sort_order, name');
$rows = $stmt->fetchAll();
$grouped = [];
foreach (array_keys(LIST_CATEGORIES) as $cat) $grouped[$cat] = [];
foreach ($rows as $r) $grouped[$r['category']][] = $r;
echo json_encode($grouped);
