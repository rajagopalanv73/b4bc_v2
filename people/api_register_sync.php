<?php
/**
 * api_register_sync.php
 * Webhook endpoint to sync Elementor Form registrations into the b4b_members table.
 * 
 * Instructions:
 * 1. In Elementor Form > Actions After Submit > Add "Webhook"
 * 2. Webhook URL: https://<your-local-url>/b4bcCardViewer/people/api_register_sync.php?token=b4bc_sync_secret_2026
 * 3. Elementor automatically sends fields either as form-data or JSON.
 */

require 'members_db.php';
// Enable logging for debugging incoming payloads
$log_file = __DIR__ . '/webhook_sync_log.txt';

// Security Token check
$token = $_GET['token'] ?? '';
if ($token !== 'b4bc_sync_secret_2026') {
    http_response_code(401);
    die(json_encode(["error" => "Unauthorized. Invalid Token."]));
}

// Read raw POST data (since Elementor webhooks often send JSON)
$raw_post = file_get_contents('php://input');

// Log incoming request
$log_msg = date('Y-m-d H:i:s') . "\n";
$log_msg .= "Raw POST: " . $raw_post . "\n";
$log_msg .= "----------------------------------------\n";
file_put_contents($log_file, $log_msg, FILE_APPEND);

$data = [];

// Parse Data based on Content-Type
$content_type = $_SERVER["CONTENT_TYPE"] ?? '';
if (strpos($content_type, 'application/json') !== false) {
    $data = json_decode($raw_post, true);
} else {
    $data = $_POST;
}

if (empty($data)) {
    http_response_code(400);
    die(json_encode(["error" => "No data received."]));
}

// ---------------------------------------------------------
// MAP FIELDS
// Elementor assigns Keys based on field labels or IDs.
// We aggressively look for common keys. 
// You might need to adjust these to match your exact Elementor Form field IDs.
// ---------------------------------------------------------

function get_field($data, $keys) {
    foreach ($keys as $k) {
        if (!empty($data[$k])) return trim($data[$k]); // exact match
        // Also check case-insensitive or partial match in JSON keys
        foreach ($data as $d_key => $d_val) {
            if (stripos($d_key, $k) !== false) return trim($d_val);
        }
    }
    return '';
}

// Mapping arrays (add elementor field IDs here if they are custom like 'form_fields[Name]')
$member_name = get_field($data, ['name', 'full_name', 'member_name', 'first_name']);
$phone       = get_field($data, ['phone', 'mobile', 'cell', 'phone_number', 'contact']);
$email       = get_field($data, ['email', 'email_address']);
$company     = get_field($data, ['company', 'business_name', 'organization', 'company_name']);
$biz_area    = get_field($data, ['business_area', 'area', 'profession']);
$services    = get_field($data, ['service_provided', 'services', 'offerings']);
$zone        = get_field($data, ['zone', 'member_zone']);

// Basic validation
if (empty($phone) || empty($member_name)) {
    http_response_code(400);
    die(json_encode(["error" => "Missing required fields (Name or Phone). Check webhook_sync_log.txt to see the keys Elementor sent."]));
}

// Generate a random Member Registered ID if not inserting one directly
$member_registered_id = 'WEB-' . time() . rand(10, 99);

// Check if member exists via Phone or Email
$stmt = $mysqli->prepare("SELECT member_id FROM b4b_members WHERE phone_number = ? OR (email_address != '' AND email_address = ?) LIMIT 1");
$existing_id = 0;

if ($stmt) {
    $stmt->bind_param("ss", $phone, $email);
    $stmt->execute();
    $stmt->bind_result($id);
    if ($stmt->fetch()) {
        $existing_id = $id;
    }
    $stmt->close();
}

if ($existing_id > 0) {
    // UPDATE EXISTING
    $upd = $mysqli->prepare("UPDATE b4b_members SET member_name=?, email_address=?, company=?, business_area=?, service_provided=?, member_zone=?, updated_at=NOW() WHERE member_id=?");
    if ($upd) {
        $upd->bind_param("ssssssi", $member_name, $email, $company, $biz_area, $services, $zone, $existing_id);
        $upd->execute();
        $upd->close();
    }
    echo json_encode(["status" => "success", "action" => "updated", "member_id" => $existing_id]);
} else {
    // INSERT NEW
    $ins = $mysqli->prepare("INSERT INTO b4b_members (member_registered_id, member_name, phone_number, email_address, company, business_area, service_provided, member_zone, member_status, date_of_joining) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, CURDATE())");
    if ($ins) {
        $ins->bind_param("ssssssss", $member_registered_id, $member_name, $phone, $email, $company, $biz_area, $services, $zone);
        $ins->execute();
        $new_id = $ins->insert_id;
        $ins->close();
        echo json_encode(["status" => "success", "action" => "inserted", "member_id" => $new_id]);
    } else {
        http_response_code(500);
        echo json_encode(["error" => "Database Insert failed."]);
    }
}
