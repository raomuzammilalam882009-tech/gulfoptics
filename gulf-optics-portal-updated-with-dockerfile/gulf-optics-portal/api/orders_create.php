<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');
require_login();

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) { http_response_code(400); die(json_encode(['error' => 'Invalid input'])); }

$requiredTop = ['customer_name','order_date','delivery_date'];
$missing = [];
foreach ($requiredTop as $f) if (!isset($data[$f]) || $data[$f] === '') $missing[] = $f;

$items = $data['items'] ?? [];
if (!is_array($items) || count($items) === 0) $missing[] = 'items';

if ($missing) {
    http_response_code(422);
    die(json_encode(['error' => 'Missing fields: ' . implode(', ', $missing)]));
}

foreach ($items as $i => $item) {
    if (empty($item['frame_type'])) {
        http_response_code(422);
        die(json_encode(['error' => 'Frame type is required for frame #' . ($i + 1)]));
    }
    if (empty($item['lens_type'])) {
        http_response_code(422);
        die(json_encode(['error' => 'Lens type is required for frame #' . ($i + 1)]));
    }
    if (!isset($item['selling_price']) || $item['selling_price'] === '') {
        http_response_code(422);
        die(json_encode(['error' => 'Total price is required for frame #' . ($i + 1)]));
    }
}

$pdo = get_db();

// Order numbers: A0001..A9999, then B0001..B9999, then C0001... generated from
// a strictly-increasing counter so numbering never repeats or collides, even
// with two staff saving at the same moment.
function next_order_number(PDO $pdo) {
    $pdo->exec('INSERT INTO order_seq () VALUES ()');
    $seq = (int)$pdo->lastInsertId();
    $letterIndex = intdiv($seq - 1, 9999);
    $withinLetter = (($seq - 1) % 9999) + 1;
    $letter = chr(65 + ($letterIndex % 26)); // wraps Z -> A again after 26*9999 orders
    return $letter . str_pad((string)$withinLetter, 4, '0', STR_PAD_LEFT);
}

$groupId = count($items) > 1 ? bin2hex(random_bytes(8)) : null;
$groupCount = count($items);
$status = in_array($data['status'] ?? '', ['Pending','Delivered']) ? $data['status'] : 'Pending';

// If a frame's brand is free-typed and isn't already in the Brands master list
// (case-insensitively), add it automatically so it shows up in the autocomplete
// next time. Never touches historical orders — this only affects the shared
// list_items table used for future suggestions.
function ensure_brand_exists(PDO $pdo, $rawBrand) {
    $name = trim((string)$rawBrand);
    if ($name === '') return null;
    $check = $pdo->prepare('SELECT id, is_active, name FROM list_items WHERE category = ? AND LOWER(name) = LOWER(?)');
    $check->execute(['brand', $name]);
    $existing = $check->fetch();
    if ($existing) {
        if (!$existing['is_active']) {
            $pdo->prepare('UPDATE list_items SET is_active = 1 WHERE id = ?')->execute([$existing['id']]);
        }
        return $existing['name']; // reuse the capitalization already on file
    }
    $orderStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order),0) FROM list_items WHERE category = ?');
    $orderStmt->execute(['brand']);
    $nextOrder = (int)$orderStmt->fetchColumn() + 1;
    $pdo->prepare('INSERT INTO list_items (category, name, sort_order) VALUES (?,?,?)')
        ->execute(['brand', $name, $nextOrder]);
    return $name;
}

$sql = "INSERT INTO orders
  (order_number, group_id, group_count, customer_name, contact_number, email, order_date, order_time, delivery_date,
   brand, frame_type, frame_model, frame_photo, lens_type, lens_colour, product_quality, remarks,
   r_sph, r_cyl, r_axis, r_dist_sph, r_dist_cyl, r_dist_axis, r_near_sph, r_near_cyl, r_near_axis, r_near_add,
   l_sph, l_cyl, l_axis, l_dist_sph, l_dist_cyl, l_dist_axis, l_near_sph, l_near_cyl, l_near_axis, l_near_add,
   selling_price, advance_amount, status, public_token)
  VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
$stmt = $pdo->prepare($sql);

// Time is stamped by the server in Karachi time — never trusted from the browser.
$orderTime = pk_time();

$created = [];
foreach ($items as $item) {
    $publicToken = bin2hex(random_bytes(16));
    $orderNumber = next_order_number($pdo);

    $brandName = ensure_brand_exists($pdo, $item['brand'] ?? '');

    // frame_photo must be a bare filename previously returned by
    // upload_frame_photo.php — never a path, so this can't be used for
    // path traversal or to reference an arbitrary file on disk.
    $framePhoto = null;
    if (!empty($item['frame_photo'])) {
        $candidate = basename((string)$item['frame_photo']);
        if (preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $candidate)
            && is_file(__DIR__ . '/../uploads/frames/' . $candidate)) {
            $framePhoto = $candidate;
        }
    }

    $stmt->execute([
        $orderNumber, $groupId, $groupCount,
        $data['customer_name'], $data['contact_number'] ?? null, $data['email'] ?? null,
        $data['order_date'], $orderTime, $data['delivery_date'],
        $brandName,
        $item['frame_type'], $item['frame_model'] ?? null, $framePhoto, $item['lens_type'], $item['lens_colour'] ?? null,
        $item['product_quality'] ?? null, $item['remarks'] ?? null,
        $item['r_sph'] ?? null, $item['r_cyl'] ?? null, $item['r_axis'] ?? null,
        $item['r_dist_sph'] ?? null, $item['r_dist_cyl'] ?? null, $item['r_dist_axis'] ?? null,
        $item['r_near_sph'] ?? null, $item['r_near_cyl'] ?? null, $item['r_near_axis'] ?? null, $item['r_near_add'] ?? null,
        $item['l_sph'] ?? null, $item['l_cyl'] ?? null, $item['l_axis'] ?? null,
        $item['l_dist_sph'] ?? null, $item['l_dist_cyl'] ?? null, $item['l_dist_axis'] ?? null,
        $item['l_near_sph'] ?? null, $item['l_near_cyl'] ?? null, $item['l_near_axis'] ?? null, $item['l_near_add'] ?? null,
        $item['selling_price'], $item['advance_amount'] ?? 0,
        $status, $publicToken,
    ]);
    $created[] = ['id' => $pdo->lastInsertId(), 'order_number' => $orderNumber, 'public_token' => $publicToken];
}

echo json_encode(['ok' => true, 'orders' => $created]);
