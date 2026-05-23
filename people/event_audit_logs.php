<?php
// View registration cancellation & attendance unmark audit history
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (empty($_SESSION['b4bc_user']) || empty($_SESSION['b4b_logged_in'])) {
    header('Location: ../index.php');
    exit;
}

require __DIR__ . '/members_db.php';
require_once __DIR__ . '/event_audit_db.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
b4bc_ensure_event_audit_tables($mysqli);

$cancellations = [];
$unmarks = [];

$res = $mysqli->query("
    SELECT l.id, l.event_id, l.member_id, l.cancelled_at, l.reason, l.done_by,
           e.event_name, m.member_registered_id, m.member_name
    FROM b4b_event_registration_cancellation_log l
    LEFT JOIN b4b_events e ON e.event_id = l.event_id
    LEFT JOIN b4b_members m ON m.member_id = l.member_id
    ORDER BY l.id DESC
    LIMIT 400
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $cancellations[] = $row;
    }
    $res->free();
}

$res2 = $mysqli->query("
    SELECT l.id, l.event_id, l.member_id, l.unmarked_at, l.reason, l.done_by,
           e.event_name, m.member_registered_id, m.member_name
    FROM b4b_event_attendance_unmark_log l
    LEFT JOIN b4b_events e ON e.event_id = l.event_id
    LEFT JOIN b4b_members m ON m.member_id = l.member_id
    ORDER BY l.id DESC
    LIMIT 400
");
if ($res2) {
    while ($row = $res2->fetch_assoc()) {
        $unmarks[] = $row;
    }
    $res2->free();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Event audit log</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
    <div class="container-fluid px-3">
        <a class="navbar-brand" href="dashboard.php">B4Bc</a>
        <div class="navbar-nav">
            <a class="nav-link text-white-50" href="events_list.php">Events</a>
            <a class="nav-link text-white-50" href="event_registrations.php">Registrations</a>
            <a class="nav-link text-white-50" href="event_attendance.php">Attendance</a>
        </div>
    </div>
</nav>

<div class="container-fluid px-3 pb-5">
    <h1 class="fs-4 fw-semibold mb-2">Event audit log</h1>
    <p class="text-muted small mb-4">Registration cancellations and attendance unmarks (reason, time, logged-in user). Latest 400 rows per table.</p>

    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="tab-cancel" data-bs-toggle="tab" data-bs-target="#pane-cancel" type="button" role="tab">
                Registration cancellations (<?= count($cancellations) ?>)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-unmark" data-bs-toggle="tab" data-bs-target="#pane-unmark" type="button" role="tab">
                Attendance unmarks (<?= count($unmarks) ?>)
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="pane-cancel" role="tabpanel">
            <?php if (empty($cancellations)): ?>
                <p class="text-muted">No cancellation records yet.</p>
            <?php else: ?>
                <div class="table-responsive border rounded bg-white shadow-sm">
                    <table class="table table-sm table-striped align-middle mb-0">
                        <thead class="table-light">
                        <tr>
                            <th class="text-nowrap">When</th>
                            <th class="text-nowrap">Event</th>
                            <th class="text-nowrap">Card ID</th>
                            <th>Name</th>
                            <th>Reason</th>
                            <th class="text-nowrap">Done by</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($cancellations as $r): ?>
                            <tr>
                                <td class="text-nowrap small"><?= htmlspecialchars((string) $r['cancelled_at']) ?></td>
                                <td class="small"><?= htmlspecialchars(($r['event_name'] ?? '') . ' (#' . (int) $r['event_id'] . ')') ?></td>
                                <td class="font-monospace small"><?= htmlspecialchars((string) ($r['member_registered_id'] ?? '')) ?></td>
                                <td class="small"><?= htmlspecialchars((string) ($r['member_name'] ?? '')) ?></td>
                                <td class="small"><?= nl2br(htmlspecialchars((string) $r['reason'])) ?></td>
                                <td class="text-nowrap small"><?= htmlspecialchars((string) $r['done_by']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <div class="tab-pane fade" id="pane-unmark" role="tabpanel">
            <?php if (empty($unmarks)): ?>
                <p class="text-muted">No attendance unmark records yet.</p>
            <?php else: ?>
                <div class="table-responsive border rounded bg-white shadow-sm">
                    <table class="table table-sm table-striped align-middle mb-0">
                        <thead class="table-light">
                        <tr>
                            <th class="text-nowrap">When</th>
                            <th class="text-nowrap">Event</th>
                            <th class="text-nowrap">Card ID</th>
                            <th>Name</th>
                            <th>Reason</th>
                            <th class="text-nowrap">Done by</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($unmarks as $r): ?>
                            <tr>
                                <td class="text-nowrap small"><?= htmlspecialchars((string) $r['unmarked_at']) ?></td>
                                <td class="small"><?= htmlspecialchars(($r['event_name'] ?? '') . ' (#' . (int) $r['event_id'] . ')') ?></td>
                                <td class="font-monospace small"><?= htmlspecialchars((string) ($r['member_registered_id'] ?? '')) ?></td>
                                <td class="small"><?= htmlspecialchars((string) ($r['member_name'] ?? '')) ?></td>
                                <td class="small"><?= nl2br(htmlspecialchars((string) $r['reason'])) ?></td>
                                <td class="text-nowrap small"><?= htmlspecialchars((string) $r['done_by']) ?></td>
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
