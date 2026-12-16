<?php
// Authoritative Karachi clock. The browser uses this once to measure how far
// the device clock is off, so the on-screen clock is right even if the
// computer's own date/time or time zone is wrong.
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode([
    'epoch_ms' => (int)round(microtime(true) * 1000),
    'date'     => date('Y-m-d'),
    'time'     => date('H:i:s'),
    'tz'       => APP_TZ,
]);
