<?php
session_start();
require_once __DIR__ . '/no_cache.php';
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ../index.php');
    exit;
}

require __DIR__ . '/members_db.php';
require_once __DIR__ . '/chapter_schema.php';
b4b_chapter_ensure_schema($mysqli);

$username = $_SESSION['b4bc_user'] ?? '';
$parts = explode('_', $username);
$userZone = isset($parts[1]) ? strtoupper($parts[1]) : '';
$isAdmin = ($userZone === 'ADMIN');

$message = '';
if (isset($_GET['msg'])) {
    $message = trim((string) $_GET['msg']);
}

$zoneFilter = ($isAdmin && isset($_GET['zone_filter'])) ? trim((string) $_GET['zone_filter']) : '';

$sql = "
SELECT c.chapter_id, c.chapter_name, c.zone, c.address, c.created_at,
       (SELECT COUNT(*) FROM b4b_members m WHERE m.chapter_id = c.chapter_id) AS member_count
FROM b4b_chapters c
WHERE 1=1
";
if ($zoneFilter !== '' && $isAdmin) {
    $safe = $mysqli->real_escape_string($zoneFilter);
    $sql .= " AND UPPER(TRIM(c.zone)) = UPPER('$safe')";
}
$sql .= ' ORDER BY c.zone ASC, c.chapter_name ASC';

$chapters = [];
$res = $mysqli->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $chapters[] = $row;
    }
    $res->free();
} else {
    die('Error loading chapters: ' . htmlspecialchars($mysqli->error));
}

$availableZones = [];
if ($isAdmin) {
    $zRes = $mysqli->query("SELECT DISTINCT member_zone FROM b4b_members WHERE member_zone != '' ORDER BY member_zone ASC");
    if ($zRes) {
        while ($zRow = $zRes->fetch_assoc()) {
            $availableZones[] = $zRow['member_zone'];
        }
        $zRes->free();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Chapters</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="min-vh-100 d-flex flex-column bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-3 mb-md-4">
    <div class="container-fluid px-3 px-sm-4">
        <a class="navbar-brand py-2" href="dashboard.php">B4Bc</a>
        <button class="navbar-toggler py-2" type="button" data-bs-toggle="collapse" data-bs-target="#chNav"
                aria-controls="chNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="chNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 pt-2 pt-lg-0">
                <li class="nav-item"><a class="nav-link py-2 py-lg-1" href="dashboard.php">Dashboard</a></li>
                <li class="nav-item"><a class="nav-link py-2 py-lg-1" href="members.php">Members</a></li>
                <li class="nav-item"><a class="nav-link py-2 py-lg-1" href="events_list.php">Events</a></li>
                <li class="nav-item"><a class="nav-link active py-2 py-lg-1" aria-current="page" href="chapters_list.php">Chapters</a></li>
            </ul>
            <div class="d-grid d-lg-inline-block pb-3 pb-lg-0">
                <a href="chapter_edit.php" class="btn btn-success btn-sm">+ Add chapter</a>
            </div>
        </div>
    </div>
</nav>

<div class="container-fluid px-3 px-sm-4 px-lg-5 pb-4 flex-grow-1">
    <h1 class="fs-3 fw-semibold mb-3">Chapter management</h1>

    <?php if ($message !== ''): ?>
        <div class="alert alert-info alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="d-grid gap-2 d-sm-flex flex-wrap mb-3">
        <a href="chapter_edit.php" class="btn btn-success">Add chapter</a>
        <a href="member_chapter_audit_logs.php" class="btn btn-outline-secondary">Member/Chapter audit log</a>
        <a href="chapter_position_types.php" class="btn btn-outline-primary">Leadership roles</a>
        <a href="dashboard.php" class="btn btn-secondary ms-sm-auto">← Back to Dashboard</a>
    </div>

    <?php if ($isAdmin): ?>
        <form method="get" class="row g-2 align-items-end mb-3">
            <div class="col-auto">
                <label class="form-label small mb-0" for="zone_filter">Zone</label>
                <select name="zone_filter" id="zone_filter" class="form-select form-select-sm">
                    <option value="">All zones</option>
                    <?php foreach ($availableZones as $z): ?>
                        <option value="<?php echo htmlspecialchars($z); ?>" <?php echo $zoneFilter === $z ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars(ucwords(strtolower($z))); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <?php if ($zoneFilter !== ''): ?>
                    <a href="chapters_list.php" class="btn btn-sm btn-outline-secondary">Clear</a>
                <?php endif; ?>
            </div>
        </form>
    <?php endif; ?>

    <div class="card shadow-sm">
        <div class="card-header py-3">Chapters</div>
        <div class="card-body p-0 p-md-2">
            <?php if (empty($chapters)): ?>
                <p class="mb-0 p-3 text-muted">No chapters yet. Create one to get started.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle mb-0">
                        <thead class="table-light">
                        <tr>
                            <th class="text-end text-muted">#</th>
                            <th>Name</th>
                            <th>Zone</th>
                            <th class="d-none d-md-table-cell">Address</th>
                            <th class="text-nowrap">Created</th>
                            <th class="text-nowrap">Members</th>
                            <th>Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($chapters as $idx => $c): ?>
                            <tr>
                                <td class="text-end text-muted"><?php echo $idx + 1; ?></td>
                                <td><?php echo htmlspecialchars($c['chapter_name']); ?></td>
                                <td><?php echo htmlspecialchars(ucwords(strtolower($c['zone']))); ?></td>
                                <td class="d-none d-md-table-cell small"><?php echo htmlspecialchars(mb_strimwidth($c['address'] ?? '', 0, 48, '…')); ?></td>
                                <td class="text-nowrap small">
                                    <?php
                                    echo !empty($c['created_at'])
                                        ? htmlspecialchars(date('d-M-Y', strtotime($c['created_at'])))
                                        : '—';
                                    ?>
                                </td>
                                <td><?php echo (int) $c['member_count']; ?></td>
                                <td class="text-nowrap">
                                    <a href="chapter_edit.php?chapter_id=<?php echo (int) $c['chapter_id']; ?>"
                                       class="btn btn-sm btn-primary">Edit</a>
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
