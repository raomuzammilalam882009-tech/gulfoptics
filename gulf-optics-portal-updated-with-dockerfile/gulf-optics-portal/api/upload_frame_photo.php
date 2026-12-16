<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');
require_login();

// Optional frame-photo upload. Called independently from order save so the
// New Order form can preview the image immediately; the returned filename is
// then sent along with the rest of the order in orders_create.php.
//
// Security:
// - Never trusts the client-supplied filename or extension alone.
// - Verifies the real file content (finfo) is one of the allowed image types.
// - Generates a random server-side filename (no user input in the path).
// - Rejects oversized files.
// - Stores outside of any directory that executes PHP (see uploads/frames/.htaccess).

if (empty($_FILES['photo']) || $_FILES['photo']['error'] === UPLOAD_ERR_NO_FILE) {
    http_response_code(422);
    die(json_encode(['error' => 'No file received']));
}

$file = $_FILES['photo'];

if ($file['error'] !== UPLOAD_ERR_OK) {
    http_response_code(422);
    die(json_encode(['error' => 'Upload failed (code ' . $file['error'] . ')']));
}

$maxBytes = 8 * 1024 * 1024; // 8 MB
if ($file['size'] > $maxBytes) {
    http_response_code(422);
    die(json_encode(['error' => 'Image is too large. Maximum size is 8 MB.']));
}

// Verify the actual file content, not the extension or the browser-supplied
// MIME type (both are attacker-controlled).
$finfo = new finfo(FILEINFO_MIME_TYPE);
$realMime = $finfo->file($file['tmp_name']);

$allowed = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

if (!isset($allowed[$realMime])) {
    http_response_code(422);
    die(json_encode(['error' => 'Only JPG, PNG, or WEBP images are allowed.']));
}

// Double-check it's a genuine image (getimagesize fails on non-images/corrupt files).
if (@getimagesize($file['tmp_name']) === false) {
    http_response_code(422);
    die(json_encode(['error' => 'File is not a valid image.']));
}

$ext = $allowed[$realMime];
$uploadDir = __DIR__ . '/../uploads/frames/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Random filename — never derived from the customer's original filename.
$filename = bin2hex(random_bytes(16)) . '.' . $ext;
$destination = $uploadDir . $filename;

if (!move_uploaded_file($file['tmp_name'], $destination)) {
    http_response_code(500);
    die(json_encode(['error' => 'Could not save the uploaded image.']));
}

echo json_encode(['ok' => true, 'filename' => $filename]);
