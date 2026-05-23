<?php
session_start();
require_once __DIR__ . '/no_cache.php';
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ../index.php');
    exit;
}

require __DIR__ . '/members_db.php';
require_once __DIR__ . '/member_chapter_audit_db.php';
b4bc_ensure_member_chapter_audit_tables($mysqli);

$rows = [];
$q = $mysqli->query("
    SELECT id, created_at, activity_type, member_id, chapter_id, member_registered_id, member_name, member_zone, done_by, detail
    FROM b4b_member_chapter_activity_log
    ORDER BY id DESC
    LIMIT 500
");
if ($q) {
    while ($r = $q->fetch_assoc()) {
        $rows[] = $r;
    }
    $q->free();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Member/Chapter Audit Log</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light min-vh-100">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-3">
    <div class="container-fluid px-3">
        <a class="navbar-brand" href="dashboard.php">B4Bc</a>
        <div class="navbar-nav">
            <a class="nav-link text-white-50" href="members.php">Members</a>
            <a class="nav-link text-white-50" href="chapters_list.php">Chapters</a>
        </div>
    </div>
</nav>

<div class="container-fluid px-3 pb-5">
    <h1 class="fs-4 fw-semibold mb-2">Member and chapter audit log</h1>
    <p class="text-muted small mb-4">Tracks member creation and member removals from chapters. Showing latest 500 rows.</p>

    <?php if (empty($rows)): ?>
        <div class="alert alert-info">No audit records yet.</div>
    <?php else: ?>
        <div class="table-responsive border rounded bg-white shadow-sm">
            <table class="table table-sm table-striped align-middle mb-0">
                <thead class="table-light">
                <tr>
                    <th class="text-nowrap">When</th>
                    <th class="text-nowrap">Activity</th>
                    <th class="text-nowrap">member_id</th>
                    <th class="text-nowrap">chapter_id</th>
                    <th class="text-nowrap">Card ID</th>
                    <th>Name</th>
                    <th>Zone</th>
                    <th class="text-nowrap">Done by</th>
                    <th>Detail</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="text-nowrap small"><?= htmlspecialchars((string)$r['created_at']) ?></td>
                        <td class="small"><?= htmlspecialchars((string)$r['activity_type']) ?></td>
                        <td class="text-nowrap"><?= (int)$r['member_id'] ?></td>
                        <td class="text-nowrap"><?= $r['chapter_id'] !== null ? (int)$r['chapter_id'] : '—' ?></td>
                        <td class="font-monospace small"><?= htmlspecialchars((string)($r['member_registered_id'] ?? '')) ?></td>
                        <td class="small"><?= htmlspecialchars((string)($r['member_name'] ?? '')) ?></td>
                        <td class="small"><?= htmlspecialchars((string)($r['member_zone'] ?? '')) ?></td>
                        <td class="small text-nowrap"><?= htmlspecialchars((string)$r['done_by']) ?></td>
                        <td class="small text-muted"><?= htmlspecialchars((string)($r['detail'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
