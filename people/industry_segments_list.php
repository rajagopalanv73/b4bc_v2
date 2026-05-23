<?php
session_start();
require_once __DIR__ . '/no_cache.php';
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ../index.php');
    exit;
}

require __DIR__ . '/members_db.php';
require_once __DIR__ . '/industry_segment_schema.php';
b4b_industry_segment_ensure_schema($mysqli);

$message = trim((string) ($_GET['msg'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_segment') {
    $segmentId = (int) ($_POST['segment_id'] ?? 0);
    $result = b4b_industry_segment_delete($mysqli, $segmentId);
    if ($result['ok']) {
        header('Location: industry_segments_list.php?msg=' . rawurlencode($result['message']));
        exit;
    }
    $message = $result['message'];
}

$sql = "
SELECT s.segment_id, s.segment_name, s.description, s.sort_order, s.is_active, s.created_at,
       (SELECT COUNT(*) FROM b4b_industry_segment_assignments a
        WHERE a.segment_id = s.segment_id AND a.end_date IS NULL) AS active_assignments,
       (SELECT COUNT(*) FROM b4b_members m WHERE m.industry = s.segment_id) AS member_count
FROM b4b_industry_segments s
ORDER BY s.sort_order ASC, s.segment_name ASC
";
$segments = [];
$res = $mysqli->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $segments[] = $row;
    }
    $res->free();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Industry Segments (ISCW)</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="min-vh-100 d-flex flex-column bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-3 mb-md-4">
    <div class="container-fluid px-3 px-sm-4">
        <a class="navbar-brand py-2" href="dashboard.php">B4BC</a>
        <div class="d-grid d-lg-inline-block pb-3 pb-lg-0">
            <a href="industry_segment_edit.php" class="btn btn-success btn-sm">+ Add segment</a>
        </div>
    </div>
</nav>

<div class="container-fluid px-3 px-sm-4 px-lg-5 pb-4 flex-grow-1">
    <h1 class="fs-3 fw-semibold mb-1">Industry Segment Coordination Wing</h1>
    <p class="text-muted mb-3">Manage industry segments and assign members to Lead Coordinator, Coordinator, and Wing Member roles.</p>

    <?php if ($message !== ''): ?>
        <div class="alert alert-info alert-dismissible fade show"><?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="industry_segment_edit.php" class="btn btn-success">Add segment</a>
        <a href="industry_segment_roles.php" class="btn btn-outline-primary">Manage roles</a>
        <a href="dashboard.php" class="btn btn-secondary ms-sm-auto">← Dashboard</a>
    </div>

    <div class="card shadow-sm">
        <div class="card-header py-3">Industry segments</div>
        <div class="card-body p-0 p-md-2">
            <?php if (empty($segments)): ?>
                <p class="mb-0 p-3 text-muted">No segments yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle mb-0">
                        <thead class="table-light">
                        <tr>
                            <th class="text-end text-muted">#</th>
                            <th>Segment</th>
                            <th class="d-none d-lg-table-cell">Description</th>
                            <th>Active roles</th>
                            <th>Members</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($segments as $idx => $s): ?>
                            <tr>
                                <td class="text-end text-muted"><?= $idx + 1 ?></td>
                                <td><?= htmlspecialchars($s['segment_name']) ?></td>
                                <td class="d-none d-lg-table-cell small text-muted">
                                    <?= htmlspecialchars(mb_strimwidth((string) ($s['description'] ?? ''), 0, 60, '…')) ?>
                                </td>
                                <td><?= (int) $s['active_assignments'] ?></td>
                                <td><?= (int) ($s['member_count'] ?? 0) ?></td>
                                <td>
                                    <?php if ((int) $s['is_active'] === 1): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap">
                                    <a href="industry_segment_edit.php?segment_id=<?= (int) $s['segment_id'] ?>"
                                       class="btn btn-sm btn-primary">Edit</a>
                                    <form method="post" class="d-inline"
                                          onsubmit="return confirm('Delete this segment?\n\n• All ISCW role assignments for this segment will be removed.\n• Members linked to this industry will have industry cleared.');">
                                        <input type="hidden" name="action" value="delete_segment">
                                        <input type="hidden" name="segment_id" value="<?= (int) $s['segment_id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
