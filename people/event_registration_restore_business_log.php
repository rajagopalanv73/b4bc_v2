<?php
/**
 * View audit log from event_registration_restore_business.php.
 */
session_start();
require_once __DIR__ . '/no_cache.php';
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ../index.php');
    exit;
}
require __DIR__ . '/members_db.php';

$rows = [];
$table_ok = false;

$res = $mysqli->query("SHOW TABLES LIKE 'b4b_event_registration_restore_business_log'");
if ($res && $res->num_rows > 0) {
    $table_ok = true;
    $res->free();
}

if ($table_ok) {
    $q = $mysqli->query("
        SELECT id, created_at, event_id, search_business_name, member_id, phone_number, member_name, member_company, action, detail
        FROM b4b_event_registration_restore_business_log
        ORDER BY id DESC
        LIMIT 500
    ");
    if ($q) {
        while ($r = $q->fetch_assoc()) {
            $rows[] = $r;
        }
        $q->free();
    }
}

function action_badge_class(string $action): string
{
    return match ($action) {
        'inserted' => 'success',
        'skipped_exists', 'skipped_duplicate_input' => 'secondary',
        'not_found' => 'warning',
        'error' => 'danger',
        default => 'light',
    };
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Business restore log</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light min-vh-100">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-3">
    <div class="container-fluid px-3">
        <a class="navbar-brand" href="dashboard.php">B4Bc</a>
        <div class="navbar-nav">
            <a class="nav-link text-white-50" href="event_registration_restore_business.php">Business restore tool</a>
            <a class="nav-link text-white-50" href="events_list.php">Events</a>
        </div>
    </div>
</nav>

<div class="container-fluid px-3 pb-5">
    <h1 class="fs-4 fw-semibold mb-2">Business restore log</h1>
    <p class="text-muted small mb-4">
        Records from the business-name restore tool: searched business name, matched member, and action.
        Showing the latest 500 entries.
    </p>

    <?php if (!$table_ok): ?>
        <div class="alert alert-warning">Log table not created yet. Run <a href="event_registration_restore_business.php">business restore tool</a> once to create it.</div>
    <?php elseif (empty($rows)): ?>
        <div class="alert alert-info mb-0">No log entries yet.</div>
    <?php else: ?>
        <div class="table-responsive shadow-sm rounded border bg-white">
            <table class="table table-sm table-striped align-middle mb-0">
                <thead class="table-light">
                <tr>
                    <th class="text-nowrap">When</th>
                    <th class="text-nowrap">Event</th>
                    <th>Searched Business Name</th>
                    <th class="text-end text-nowrap">member_id</th>
                    <th>Name</th>
                    <th>Matched Company</th>
                    <th>Phone</th>
                    <th class="text-nowrap">Action</th>
                    <th>Detail</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="text-nowrap small"><?= htmlspecialchars($r['created_at']) ?></td>
                        <td class="text-nowrap"><?= (int)$r['event_id'] ?></td>
                        <td class="small"><?= htmlspecialchars((string)$r['search_business_name']) ?></td>
                        <td class="text-end font-monospace"><?= $r['member_id'] !== null ? (int)$r['member_id'] : '—' ?></td>
                        <td class="small"><?= htmlspecialchars((string)($r['member_name'] ?? '')) ?></td>
                        <td class="small"><?= htmlspecialchars((string)($r['member_company'] ?? '')) ?></td>
                        <td class="small"><?= htmlspecialchars((string)($r['phone_number'] ?? '')) ?></td>
                        <td>
                            <span class="badge bg-<?= action_badge_class((string)$r['action']) ?>">
                                <?= htmlspecialchars((string)$r['action']) ?>
                            </span>
                        </td>
                        <td class="small text-muted"><?= htmlspecialchars((string)($r['detail'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
