<?php
// serve_image.php
// Serves a BLOB image from the b4b_members table
// Usage: serve_image.php?id=42&col=profile_photo
//        serve_image.php?id=42&col=logo_image

require __DIR__ . '/members_db.php';

$member_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$col = isset($_GET['col']) ? trim($_GET['col']) : '';

// Only allow known BLOB columns
$allowed_cols = ['profile_photo', 'logo_image'];
if ($member_id <= 0 || !in_array($col, $allowed_cols, true)) {
    http_response_code(400);
    exit('Invalid request');
}

$stmt = $mysqli->prepare("SELECT $col FROM b4b_members WHERE member_id = ? LIMIT 1");
$stmt->bind_param("i", $member_id);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows === 0) {
    http_response_code(404);
    exit('Not found');
}

$stmt->bind_result($blob_data);
$stmt->fetch();
$stmt->close();

if (empty($blob_data)) {
    http_response_code(404);
    exit('No image stored');
}

// Detect MIME type from binary data
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->buffer($blob_data);
if (!$mime) $mime = 'image/jpeg'; // fallback

// Cache headers — 1 hour
header('Content-Type: ' . $mime);
header('Cache-Control: public, max-age=3600');
header('Content-Length: ' . strlen($blob_data));
echo $blob_data;
