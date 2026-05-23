<?php
// Script: import_missing_members.php
// Compares website_user_mapped_latest.csv with b4b_members on phone_number
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('output_buffering', 'off');
ob_implicit_flush(true);
if (ob_get_level()) ob_end_flush();

// Ensure run from correctly mapped dir
require __DIR__ . '/members_db.php';

$csvFile = 's:\xampp\htdocs\b4bcCardViewer\people\website_user_mapped_latest.csv';
$logFile = 's:\xampp\htdocs\b4bcCardViewer\people\import_log.txt';

if (!file_exists($csvFile)) {
    die("Error: File $csvFile does not exist.\n");
}

$logHandle = fopen($logFile, 'a');
function writeLog($msg) {
    global $logHandle;
    $timestamp = date('Y-m-d H:i:s');
    $logMsg = "[$timestamp] $msg\n";
    if ($logHandle) {
        fwrite($logHandle, $logMsg);
    }
    echo nl2br(htmlspecialchars($logMsg));
}

writeLog("--- Starting Import ---");

$inData = array_map('str_getcsv', file($csvFile));
$inHeaders = array_shift($inData);

$addedCount = 0;
$skippedCount = 0;

$checkStmt = $mysqli->prepare("SELECT member_id FROM b4b_members WHERE phone_number = ?");

$insertStmt = $mysqli->prepare("
    INSERT INTO b4b_members
        (member_registered_id, member_name, company, business_area, service_provided,
         phone_number, email_address, photo_url, company_logo, member_status, member_zone,
         date_of_joining, date_of_exit, industry)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

if (!$insertStmt) {
    die("Prepare failed: " . $mysqli->error . "\n");
}

foreach ($inData as $row) {
    if (count($row) != count($inHeaders)) continue;
    $rowData = array_combine($inHeaders, $row);
    
    $phone = trim($rowData['phone_number'] ?? '');
    
    // Display current record being processed
    $rawName = ucwords(strtolower(trim($rowData['member_name'] ?? '')));
    $rawCompany = ucwords(strtolower(trim($rowData['company'] ?? '')));
    echo "Processing: <b>$phone</b> | $rawName | $rawCompany<br>\n";
    flush();

    if (empty($phone)) {
        // Skip records without phone number
        $skippedCount++;
        continue;
    }
    
    // Check if phone number exists
    $checkStmt->bind_param("s", $phone);
    $checkStmt->execute();
    $result = $checkStmt->get_result();
    
    if ($result->num_rows > 0) {
        if ($result->num_rows > 1) {
            writeLog("Duplicate phone found in DB for $phone (Found {$result->num_rows} records)");
        }
        $skippedCount++;
        continue;
    }
    
    // Generate new registered_id (from add_member.php logic)
    $sqlMax = "SELECT IFNULL(MAX(member_id), 0) + 1 AS next_id FROM b4b_members";
    $resMax = $mysqli->query($sqlMax);
    if (!$resMax) {
        die('Failed to get next member_id: ' . $mysqli->error);
    }
    $rowMax = $resMax->fetch_assoc();
    $next = (int) $rowMax['next_id'];
    $member_registered_id = 'B4BC-' . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    
    $member_name = ucwords(strtolower(trim($rowData['member_name'] ?? '')));
    $company = ucwords(strtolower(trim($rowData['company'] ?? '')));
    $business_area = ucwords(strtolower(trim($rowData['business_area'] ?? '')));
    $service_provided = ucwords(strtolower(trim($rowData['service_provided'] ?? '')));
    $email_address = trim($rowData['email_address'] ?? '');
    
    $photo_url = trim($rowData['photo_url'] ?? '');
    if (empty($photo_url)) {
        $photo_url = "uploads/10_profile_photo_1766063605.jpg";
    }
    
    $company_logo = trim($rowData['company_logo'] ?? '');
    if (empty($company_logo)) {
        $company_logo = "uploads/10_company_logo_1766063582.png";
    }
    
    $member_status = 0; // Default active
    if (isset($rowData['member_status']) && $rowData['member_status'] !== '') {
        $member_status = (int)$rowData['member_status'];
    }
    
    $member_zone = trim($rowData['member_city'] ?? '');
    $date_of_joining = '';
    $date_of_exit = '';
    $industry = null;
    
    $insertStmt->bind_param(
        'sssssssssisssi',
        $member_registered_id,
        $member_name,
        $company,
        $business_area,
        $service_provided,
        $phone,
        $email_address,
        $photo_url,
        $company_logo,
        $member_status,
        $member_zone,
        $date_of_joining,
        $date_of_exit,
        $industry
    );
    
    if ($insertStmt->execute()) {
        $addedCount++;
        writeLog("Inserted: $member_name ($phone) -> $member_registered_id");
    } else {
        writeLog("Error inserting $member_name ($phone): " . $insertStmt->error);
    }
}

writeLog("Done! Added: $addedCount, Skipped (already exist or empty phone): $skippedCount");

if ($logHandle) {
    fclose($logHandle);
}

$checkStmt->close();
$insertStmt->close();
?>
