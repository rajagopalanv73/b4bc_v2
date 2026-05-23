<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (empty($_SESSION['b4bc_user'])) {
    header('Location: ..\index.php');
    exit;
}
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ..\index.php');
    exit;
}

require __DIR__ . '/members_db.php';
require_once __DIR__ . '/industry_segment_schema.php';
b4b_industry_segment_ensure_schema($mysqli);

$memberId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($memberId <= 0) {
    header('Location: business_directory.php');
    exit;
}

$stmt = $mysqli->prepare(
    "SELECT *
     FROM b4b_members
     WHERE member_id = ?
       AND member_status = 0
     LIMIT 1"
);
$stmt->bind_param('i', $memberId);
$stmt->execute();
$result = $stmt->get_result();
$business = $result->fetch_assoc();
$stmt->close();

if (!$business) {
    header('Location: business_directory.php');
    exit;
}

$industrySegmentId = (int) ($business['industry'] ?? 0);
$industryDisplayName = b4b_industry_segment_name_by_id(
    $mysqli,
    $industrySegmentId > 0 ? $industrySegmentId : null
);

$mainFields = [
    'member_registered_id' => 'Member ID',
    'member_name' => 'Member Name',
    'company' => 'Business Name',
    'business_area' => 'Business Area',
    'service_provided' => 'Service Provided',
    'industry' => 'Industry',
    'member_zone' => 'Zone',
    'member_city' => 'City',
    'member_state' => 'State',
    'phone_number' => 'Phone Number',
    'email_address' => 'Email Address',
];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Business Profile</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f5f7fb; }
        .profile-card { border: 0; box-shadow: 0 .4rem 1rem rgba(0, 0, 0, 0.08); }
        .label { font-weight: 600; color: #495057; }
        .value { color: #212529; word-break: break-word; }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="#">B4BC</a>
        <div class="d-grid d-lg-inline-block mt-2 mt-lg-0">
            <a href="business_directory.php?industry=<?= (int) $industrySegmentId ?>" class="btn btn-outline-light btn-sm">← Back to Directory</a>
        </div>
    </div>
</nav>

<div class="container pb-4">
    <div class="card profile-card mb-4">
        <div class="card-body p-4">
            <div class="mb-4">
                <h2 class="mb-1"><?= htmlspecialchars((string) ($business['company'] ?: 'Unnamed Business')) ?></h2>
                <p class="text-muted mb-0"><?= htmlspecialchars($industryDisplayName ?: 'Industry not available') ?></p>
            </div>

            <div class="row g-3 mb-4">
                <?php foreach ($mainFields as $field => $label): ?>
                    <div class="col-md-6">
                        <div class="border rounded p-3 h-100 bg-light-subtle">
                            <div class="label mb-1"><?= htmlspecialchars($label) ?></div>
                            <div class="value"><?= htmlspecialchars($field === 'industry' ? ($industryDisplayName !== '' ? $industryDisplayName : '-') : (string) ($business[$field] ?? '-')) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <h5 class="mb-3">Additional Details</h5>
            <div class="table-responsive">
                <table class="table table-sm table-striped align-middle mb-0">
                    <tbody>
                    <?php foreach ($business as $key => $value): ?>
                        <?php if (array_key_exists($key, $mainFields)) { continue; } ?>
                        <tr>
                            <th class="text-nowrap" style="width: 260px;"><?= htmlspecialchars(ucwords(str_replace('_', ' ', (string) $key))) ?></th>
                            <td><?= htmlspecialchars((string) ($value === null || $value === '' ? '-' : $value)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="d-flex gap-2">
        <a href="business_directory.php?industry=<?= (int) $industrySegmentId ?>" class="btn btn-secondary">← Back to Business List</a>
        <a href="members.php" class="btn btn-outline-secondary">Members</a>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
