<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');
require_login();

$data = json_decode(file_get_contents('php://input'), true);
$category = $data['category'] ?? '';
$name = trim($data['name'] ?? '');

if (!array_key_exists($category, LIST_CATEGORIES)) {
    http_response_code(422);
    die(json_encode(['error' => 'Unknown category']));
}
if ($name === '') {
    http_response_code(422);
    die(json_encode(['error' => 'Name is required']));
}

$pdo = get_db();

// Reactivate if it already exists (even if soft-deleted), otherwise insert fresh.
// Case-insensitive match so "Ray-Ban", "ray-ban" and "RAY-BAN" are treated as the
// same brand/entry instead of creating duplicates (trimming already happened above).
$check = $pdo->prepare('SELECT id, is_active, name FROM list_items WHERE category = ? AND LOWER(name) = LOWER(?)');
$check->execute([$category, $name]);
$existing = $check->fetch();

if ($existing) {
    if (!$existing['is_active']) {
        $pdo->prepare('UPDATE list_items SET is_active = 1 WHERE id = ?')->execute([$existing['id']]);
    }
    // Return the name already stored in the database (preserves the original
    // capitalization that was saved first) so callers can reuse it as-is.
    echo json_encode(['ok' => true, 'id' => $existing['id'], 'name' => $existing['name']]);
    exit;
}

$stmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order),0) FROM list_items WHERE category = ?');
$stmt->execute([$category]);
$nextOrder = (int)$stmt->fetchColumn() + 1;

$stmt = $pdo->prepare('INSERT INTO list_items (category, name, sort_order) VALUES (?,?,?)');
$stmt->execute([$category, $name, $nextOrder]);
echo json_encode(['ok' => true, 'id' => $pdo->lastInsertId(), 'name' => $name]);
