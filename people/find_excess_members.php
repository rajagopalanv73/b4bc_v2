<?php
// find_excess_members.php
// Lists b4b_members records whose phone_number is NOT in the CSV
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/members_db.php';

$csvFile = __DIR__ . '/website_user_mapped_latest.csv';

if (!file_exists($csvFile)) {
    die("Error: CSV file not found at $csvFile");
}

// Load all phone numbers from CSV into a set
$csvPhones = [];
$inData = array_map('str_getcsv', file($csvFile));
$inHeaders = array_shift($inData);
$phoneIdx = array_search('phone_number', $inHeaders);

foreach ($inData as $row) {
    if ($phoneIdx !== false && isset($row[$phoneIdx])) {
        $p = trim($row[$phoneIdx]);
        if ($p !== '') {
            $csvPhones[$p] = true;
        }
    }
}

// Fetch all members from DB
$result = $mysqli->query("SELECT member_id, member_registered_id, member_name, company, phone_number, email_address, member_zone FROM b4b_members ORDER BY member_name");
if (!$result) {
    die("Query failed: " . $mysqli->error);
}

$excessMembers = [];
while ($row = $result->fetch_assoc()) {
    $dbPhone = trim($row['phone_number'] ?? '');
    if ($dbPhone === '' || !isset($csvPhones[$dbPhone])) {
        $excessMembers[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Excess Members (Not in CSV)</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f0f2f5; padding: 20px; }
        h2 { color: #333; }
        .summary { margin-bottom: 15px; font-size: 15px; color: #555; }
        table { width: 100%; border-collapse: collapse; background: #fff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        th { background: #007bff; color: #fff; padding: 10px 12px; text-align: left; font-size: 14px; }
        td { padding: 9px 12px; border-bottom: 1px solid #eee; font-size: 13px; }
        tr:last-child td { border-bottom: none; }
        tr:hover td { background: #f8f9ff; }
        .badge-empty { color: #aaa; font-style: italic; }
    </style>
</head>
<body>
<h2>⚠️ Members in DB Not Found in CSV</h2>
<div class="summary">
    CSV records: <b><?= count($inData) ?></b> &nbsp;|&nbsp;
    DB excess records: <b><?= count($excessMembers) ?></b>
</div>

<?php if (empty($excessMembers)): ?>
    <p style="color:green;">✅ All database records match the CSV!</p>
<?php else: ?>
<table>
    <thead>
        <tr>
            <th>#</th>
            <th>Reg. ID</th>
            <th>Name</th>
            <th>Company</th>
            <th>Phone Number</th>
            <th>Email</th>
            <th>Zone</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($excessMembers as $i => $m): ?>
        <tr>
            <td><?= $i + 1 ?></td>
            <td><?= htmlspecialchars($m['member_registered_id'] ?? '') ?></td>
            <td><?= htmlspecialchars($m['member_name'] ?? '') ?></td>
            <td><?= htmlspecialchars($m['company'] ?? '') ?></td>
            <td><?= $m['phone_number'] !== '' ? htmlspecialchars($m['phone_number']) : '<span class="badge-empty">No phone</span>' ?></td>
            <td><?= htmlspecialchars($m['email_address'] ?? '') ?></td>
            <td><?= htmlspecialchars($m['member_zone'] ?? '') ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
</body>
</html>
