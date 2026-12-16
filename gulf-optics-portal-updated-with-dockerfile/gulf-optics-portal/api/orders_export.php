<?php
require_once __DIR__ . '/../config.php';
require_login();

$dateParam = $_GET['date'] ?? 'today';
$date = $dateParam === 'today' ? pk_today() : $dateParam;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = pk_today();
}

$pdo = get_db();
$stmt = $pdo->prepare(
    'SELECT order_number, customer_name, contact_number, email, order_date, order_time, delivery_date,
            brand, frame_type, frame_model, lens_type, lens_colour, product_quality,
            selling_price, advance_amount, status, is_returned,
            r_sph, r_cyl, r_axis, l_sph, l_cyl, l_axis
     FROM orders WHERE order_date = ? ORDER BY order_time, id'
);
$stmt->execute([$date]);
$rows = $stmt->fetchAll();

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="gulf-optics-orders-' . $date . '.csv"');

$out = fopen('php://output', 'w');
fputs($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens it cleanly

fputcsv($out, [
    'Order Number','Customer Name','Contact Number','Email','Order Date','Order Time (PKT)','Delivery Date',
    'Brand','Frame Type','Frame Model','Lens Type','Lens Colour','Quality',
    'Selling Price (PKR)','Advance (PKR)','Pending (PKR)','Status','Returned',
    'R SPH','R CYL','R AXIS','L SPH','L CYL','L AXIS',
]);

foreach ($rows as $r) {
    $total = (float)$r['selling_price'];
    $advance = $r['status'] === 'Delivered' ? $total : (float)$r['advance_amount'];
    $pending = max(0, $total - $advance);
    fputcsv($out, [
        $r['order_number'], $r['customer_name'], $r['contact_number'], $r['email'],
        $r['order_date'], fmt_time12($r['order_time']), $r['delivery_date'],
        $r['brand'], $r['frame_type'], $r['frame_model'], $r['lens_type'], $r['lens_colour'], $r['product_quality'],
        number_format($total, 2, '.', ''), number_format($advance, 2, '.', ''), number_format($pending, 2, '.', ''),
        $r['status'], $r['is_returned'] ? 'Yes' : 'No',
        $r['r_sph'], $r['r_cyl'], $r['r_axis'], $r['l_sph'], $r['l_cyl'], $r['l_axis'],
    ]);
}
fclose($out);
