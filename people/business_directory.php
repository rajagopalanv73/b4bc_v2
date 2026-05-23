<?php
// business_directory.php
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

$selectedIndustryId = (int) ($_GET['industry'] ?? 0);

$industryMap = [];
foreach (b4b_industry_segment_active_list($mysqli) as $seg) {
    $industryMap[(int) $seg['segment_id']] = [
        'segment_name' => $seg['segment_name'],
        'sort_order' => (int) $seg['sort_order'],
        'members' => [],
    ];
}

$stmt = $mysqli->prepare(
    "SELECT m.member_id, m.member_registered_id, m.member_name, m.company, m.business_area,
            m.service_provided, m.phone_number, m.email_address, m.member_zone, m.industry,
            m.member_city, m.member_state, s.segment_name, s.sort_order
     FROM b4b_members m
     INNER JOIN b4b_industry_segments s ON s.segment_id = m.industry
     WHERE m.member_status = 0
       AND m.industry IS NOT NULL
       AND m.industry > 0
     ORDER BY s.sort_order ASC, s.segment_name ASC, m.company ASC, m.member_name ASC"
);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $segmentId = (int) ($row['industry'] ?? 0);
    if ($segmentId <= 0 || !isset($industryMap[$segmentId])) {
        continue;
    }
    $industryMap[$segmentId]['members'][] = $row;
}
$stmt->close();

$industries = array_keys($industryMap);
usort($industries, static function (int $a, int $b) use ($industryMap): int {
    $order = ($industryMap[$a]['sort_order'] ?? 0) <=> ($industryMap[$b]['sort_order'] ?? 0);
    return $order !== 0 ? $order : strcasecmp($industryMap[$a]['segment_name'], $industryMap[$b]['segment_name']);
});

$selectedBusinesses = [];
if ($selectedIndustryId > 0 && isset($industryMap[$selectedIndustryId])) {
    $selectedBusinesses = $industryMap[$selectedIndustryId]['members'];
}

$totalBusinesses = 0;
foreach ($industryMap as $group) {
    $totalBusinesses += count($group['members']);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>B4BC Business Directory</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: #f5f7fb;
        }
        .badge-count {
            font-size: 1rem;
        }
        .industry-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 1rem;
        }
        .business-grid {
            display: grid;
            gap: 1rem;
            grid-template-columns: repeat(1, minmax(0, 1fr));
        }
        @media (min-width: 576px) {
            .business-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (min-width: 768px) {
            .business-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        }
        @media (min-width: 992px) {
            .business-grid { grid-template-columns: repeat(5, minmax(0, 1fr)); }
        }
        .industry-card,
        .business-card {
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .industry-card:hover,
        .business-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 .5rem 1rem rgba(0, 0, 0, 0.08);
        }
        .industry-card.active-industry {
            border: 2px solid #0d6efd;
            background: #eaf2ff;
        }
        .card-link {
            color: inherit;
            text-decoration: none;
        }
        .card-link:hover {
            color: inherit;
        }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="#">B4BC</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navDir">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navDir">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link" href="members.php">Members</a></li>
                <li class="nav-item"><a class="nav-link active" href="business_directory.php">Business Directory</a></li>
                <li class="nav-item"><a class="nav-link" href="events_list.php">Events</a></li>
                <li class="nav-item"><a class="nav-link" href="event_attendance.php">Attendance</a></li>
            </ul>
            <div class="d-grid d-lg-inline-block mt-2 mt-lg-0">
                <a href="dashboard.php" class="btn btn-outline-light btn-sm">← Back to Dashboard</a>
            </div>
        </div>
    </div>
</nav>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="mb-0">📒 Business Directory</h1>
        <span class="badge bg-primary badge-count"><?= $totalBusinesses ?> Businesses</span>
    </div>

    <div class="card mb-4">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h5 class="mb-1">Choose an Industry</h5>
                <p class="text-muted mb-0">Pick an ISCW industry segment to view businesses in a 5-column card view.</p>
            </div>
            <?php if ($selectedIndustryId > 0): ?>
                <a href="business_directory.php" class="btn btn-outline-secondary btn-sm">Show All Industries</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (empty($industries)): ?>
        <div class="alert alert-warning">No active businesses with an industry assigned. Set industry on members from the Members list.</div>
    <?php else: ?>
        <div class="industry-grid mb-4">
            <?php foreach ($industries as $segmentId): ?>
                <?php
                $group = $industryMap[$segmentId];
                $industryCount = count($group['members']);
                if ($industryCount === 0) {
                    continue;
                }
                ?>
                <a class="card-link" href="business_directory.php?industry=<?= (int) $segmentId ?>">
                    <div class="card industry-card h-100 <?= $selectedIndustryId === $segmentId ? 'active-industry' : '' ?>">
                        <div class="card-body">
                            <h6 class="mb-2"><?= htmlspecialchars($group['segment_name']) ?></h6>
                            <span class="badge bg-info text-dark"><?= $industryCount ?> Businesses</span>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($selectedIndustryId > 0): ?>
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 class="mb-0">Businesses in <?= htmlspecialchars($industryMap[$selectedIndustryId]['segment_name'] ?? '') ?></h4>
            <span class="badge bg-dark"><?= count($selectedBusinesses) ?> Results</span>
        </div>

        <?php if (empty($selectedBusinesses)): ?>
            <div class="alert alert-secondary">No businesses found in this industry.</div>
        <?php else: ?>
            <div class="business-grid mb-4">
                <?php foreach ($selectedBusinesses as $business): ?>
                    <a class="card-link" href="business_profile.php?id=<?= (int) $business['member_id'] ?>">
                        <div class="card business-card h-100">
                            <div class="card-body">
                                <h6 class="card-title mb-2"><?= htmlspecialchars($business['company'] ?: 'Unnamed Business') ?></h6>
                                <p class="text-muted small mb-2"><?= htmlspecialchars($business['member_name'] ?: 'Member name not set') ?></p>
                                <p class="mb-1 small"><strong>Zone:</strong> <?= htmlspecialchars($business['member_zone'] ?: '-') ?></p>
                                <p class="mb-1 small"><strong>City:</strong> <?= htmlspecialchars($business['member_city'] ?: '-') ?></p>
                                <p class="mb-0 small text-truncate"><strong>Phone:</strong> <?= htmlspecialchars($business['phone_number'] ?: '-') ?></p>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <div class="mt-3 mb-4">
        <a href="members.php" class="btn btn-secondary">← Back to Members</a>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
