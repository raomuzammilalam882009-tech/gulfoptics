<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');
require_login();

$pdo = get_db();
$range = $_GET['range'] ?? 'day';
if (!in_array($range, ['day','month','year'])) $range = 'day';

$today = pk_today();   // Karachi "today", used everywhere instead of MySQL CURDATE()
switch ($range) {
    case 'day':
        $start = $today; $end = $today; break;
    case 'month':
        $start = date('Y-m-01'); $end = date('Y-m-t'); break;
    case 'year':
        $start = date('Y-01-01'); $end = date('Y-12-31'); break;
}

function scalar($pdo, $sql, $params) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $v = $stmt->fetchColumn();
    return $v === false || $v === null ? 0 : $v;
}

$revenue = scalar($pdo, "SELECT COALESCE(SUM(selling_price),0) FROM orders WHERE is_returned=0 AND order_date BETWEEN ? AND ?", [$start,$end]);
$advance_collected = scalar($pdo, "SELECT COALESCE(SUM(CASE WHEN status='Delivered' THEN selling_price ELSE advance_amount END),0) FROM orders WHERE is_returned=0 AND order_date BETWEEN ? AND ?", [$start,$end]);
$pending_amount = scalar($pdo, "SELECT COALESCE(SUM(CASE WHEN status='Delivered' THEN 0 ELSE selling_price - advance_amount END),0) FROM orders WHERE is_returned=0 AND order_date BETWEEN ? AND ?", [$start,$end]);
$orders_count = scalar($pdo, "SELECT COUNT(*) FROM orders WHERE is_returned=0 AND order_date BETWEEN ? AND ?", [$start,$end]);
$returns_count = scalar($pdo, "SELECT COUNT(*) FROM orders WHERE is_returned=1 AND return_date BETWEEN ? AND ?", [$start,$end]);
$returns_amount = scalar($pdo, "SELECT COALESCE(SUM(selling_price),0) FROM orders WHERE is_returned=1 AND return_date BETWEEN ? AND ?", [$start,$end]);

$trend = [];
if ($range === 'day') {
    $sql = "SELECT order_date d, COALESCE(SUM(selling_price),0) rev
            FROM orders WHERE is_returned=0 AND order_date >= DATE_SUB(?, INTERVAL 13 DAY)
            GROUP BY order_date ORDER BY order_date";
    $q = $pdo->prepare($sql); $q->execute([$today]); $rows = $q->fetchAll();
    $map = [];
    foreach ($rows as $r) $map[$r['d']] = (float)$r['rev'];
    for ($i = 13; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("$today -$i day"));
        $trend[] = ['label' => date('d-m', strtotime($d)), 'value' => $map[$d] ?? 0];
    }
} elseif ($range === 'month') {
    $sql = "SELECT DATE_FORMAT(order_date,'%Y-%m') ym, COALESCE(SUM(selling_price),0) rev
            FROM orders WHERE is_returned=0 AND order_date >= DATE_SUB(?, INTERVAL 11 MONTH)
            GROUP BY ym ORDER BY ym";
    $q = $pdo->prepare($sql); $q->execute([$today]); $rows = $q->fetchAll();
    $map = [];
    foreach ($rows as $r) $map[$r['ym']] = (float)$r['rev'];
    for ($i = 11; $i >= 0; $i--) {
        $ym = date('Y-m', strtotime(date('Y-m-01', strtotime($today)) . " -$i month"));
        $trend[] = ['label' => date('m-Y', strtotime($ym.'-01')), 'value' => $map[$ym] ?? 0];
    }
} else {
    $sql = "SELECT YEAR(order_date) y, COALESCE(SUM(selling_price),0) rev
            FROM orders WHERE is_returned=0 AND order_date >= DATE_SUB(?, INTERVAL 4 YEAR)
            GROUP BY y ORDER BY y";
    $q = $pdo->prepare($sql); $q->execute([$today]); $rows = $q->fetchAll();
    $map = [];
    foreach ($rows as $r) $map[$r['y']] = (float)$r['rev'];
    $curY = (int)date('Y');
    for ($i = 4; $i >= 0; $i--) {
        $y = $curY - $i;
        $trend[] = ['label' => (string)$y, 'value' => $map[$y] ?? 0];
    }
}

$sql = "SELECT frame_model, COUNT(*) units, COALESCE(SUM(selling_price),0) revenue
        FROM orders WHERE is_returned=0 AND order_date BETWEEN ? AND ? AND frame_model IS NOT NULL AND frame_model <> ''
        GROUP BY frame_model ORDER BY units DESC LIMIT 5";
$stmt = $pdo->prepare($sql); $stmt->execute([$start,$end]);
$best = $stmt->fetchAll();

$sql = "SELECT frame_model, COUNT(*) units, COALESCE(SUM(selling_price),0) revenue
        FROM orders WHERE is_returned=0 AND order_date BETWEEN ? AND ? AND frame_model IS NOT NULL AND frame_model <> ''
        GROUP BY frame_model ORDER BY units ASC LIMIT 5";
$stmt = $pdo->prepare($sql); $stmt->execute([$start,$end]);
$low = $stmt->fetchAll();

echo json_encode([
    'range' => $range, 'start' => $start, 'end' => $end,
    'as_of_date' => $today, 'as_of_time' => pk_time(), 'tz' => APP_TZ,
    'revenue' => (float)$revenue,
    'advance_collected' => (float)$advance_collected,
    'pending_amount' => (float)$pending_amount,
    'orders_count' => (int)$orders_count,
    'returns_count' => (int)$returns_count,
    'returns_amount' => (float)$returns_amount,
    'trend' => $trend, 'best' => $best, 'low' => $low,
]);
