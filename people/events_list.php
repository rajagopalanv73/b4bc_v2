<?php
// events_list.php
session_start();
require_once 'no_cache.php';
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ..\index.php');
    exit;
}
require 'members_db.php'; // $mysqli

$message = '';
if (isset($_GET['msg'])) {
    $message = trim((string) $_GET['msg']);
}

require_once __DIR__ . '/chapter_schema.php';
b4b_chapter_ensure_schema($mysqli);

// Handle delete request
if (isset($_GET['delete_event_id'])) {
    $delId = (int)$_GET['delete_event_id'];
    if ($delId > 0) {
        // Check for child records before deleting
        $chk = $mysqli->prepare("
            SELECT 
                (SELECT COUNT(*) FROM b4b_event_attendance WHERE event_id = ?) +
                (SELECT COUNT(*) FROM b4b_event_registrations WHERE event_id = ?) AS child_count
        ");
        $chk->bind_param('ii', $delId, $delId);
        $chk->execute();
        $chk->bind_result($childCount);
        $chk->fetch();
        $chk->close();

        if ($childCount == 0) {
            $ec = $mysqli->prepare('DELETE FROM b4b_event_chapters WHERE event_id = ?');
            if ($ec) {
                $ec->bind_param('i', $delId);
                $ec->execute();
                $ec->close();
            }
            $del = $mysqli->prepare("DELETE FROM b4b_events WHERE event_id = ?");
            $del->bind_param('i', $delId);
            $del->execute();
            $message = 'Event deleted successfully.';
            $del->close();
        } else {
            $message = 'Cannot delete: event has attendance or registration records.';
        }
    }
}

// Load all events with child record counts
$events = [];
$res = $mysqli->query("
    SELECT e.event_id, e.event_name, e.event_date, e.start_time, e.end_time, e.location, e.zone, e.is_active, e.created_at,
        (SELECT COUNT(*) FROM b4b_event_attendance ea WHERE ea.event_id = e.event_id) AS att_count,
        (SELECT COUNT(*) FROM b4b_event_registrations er WHERE er.event_id = e.event_id) AS reg_count,
        (SELECT GROUP_CONCAT(c.chapter_name ORDER BY c.chapter_name SEPARATOR ', ')
         FROM b4b_event_chapters ec
         INNER JOIN b4b_chapters c ON c.chapter_id = ec.chapter_id
         WHERE ec.event_id = e.event_id) AS chapter_names
    FROM b4b_events e
    ORDER BY e.event_date DESC, e.event_id DESC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $events[] = $row;
    }
    $res->free();
} else {
    die('Error loading events: ' . htmlspecialchars($mysqli->error));
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Events List</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .table-events-wrap {
            -webkit-overflow-scrolling: touch;
        }
        @media (max-width: 767.98px) {
            .table-events-compact { font-size: 0.875rem; }
            .table-events-compact .btn-sm {
                padding: 0.35rem 0.5rem;
                font-size: 0.8rem;
            }
        }
        .events-actions {
            min-width: 12rem;
        }
        @media (min-width: 992px) {
            .events-actions { min-width: 28rem; }
        }
    </style>
</head>
<body class="min-vh-100 d-flex flex-column">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-3 mb-md-4">
    <div class="container-fluid px-3 px-sm-4">
        <a class="navbar-brand py-2" href="dashboard.php">B4Bc</a>
        <button class="navbar-toggler py-2" type="button" data-bs-toggle="collapse" data-bs-target="#eventsNav"
                aria-controls="eventsNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="eventsNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 pt-2 pt-lg-0">
                <li class="nav-item">
                    <a class="nav-link py-2 py-lg-1" href="dashboard.php">Dashboard</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link py-2 py-lg-1" href="members.php">Members</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link py-2 py-lg-1" href="event_attendance.php">Attendance</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active py-2 py-lg-1" aria-current="page" href="events_list.php">Events</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link py-2 py-lg-1" href="chapters_list.php">Chapters</a>
                </li>
            </ul>
            <div class="d-grid d-lg-inline-block pb-3 pb-lg-0">
                <a href="event_add.php" class="btn btn-success btn-sm">+ Add Event</a>
            </div>
        </div>
    </div>
</nav>

<div class="container-fluid px-3 px-sm-4 px-lg-5 pb-4 flex-grow-1">
    <h1 class="fs-3 fw-semibold mb-3 mb-md-4">Events</h1>

    <?php if ($message): ?>
        <div class="alert alert-info alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="d-grid gap-2 d-sm-flex flex-sm-row flex-wrap mb-3 mb-md-4">
        <a href="event_add.php" class="btn btn-success">Add Event</a>
        <a href="event_attendance.php" class="btn btn-outline-secondary">Mark Attendance</a>
        <a href="event_monthly_meeting.php" class="btn btn-outline-primary">Monthly meeting</a>
        <a href="event_audit_logs.php" class="btn btn-outline-secondary">Event audit log</a>
        <a href="dashboard.php" class="btn btn-secondary ms-sm-auto">← Back to Dashboard</a>
    </div>

    <div class="card shadow-sm">
        <div class="card-header py-3">
            Events List
        </div>
        <div class="card-body p-0 p-md-2">
            <?php if (empty($events)): ?>
                <p class="mb-0 p-3">No events found. Click "Add Event" to create one.</p>
            <?php else: ?>
                <div class="table-responsive table-events-wrap">
                    <table class="table table-striped table-hover align-middle table-events-compact mb-0">
                        <thead class="table-light">
                        <tr>
                            <th scope="col" class="text-nowrap text-end">#</th>
                            <th scope="col">Name</th>
                            <th scope="col" class="text-nowrap">Date</th>
                            <th scope="col" class="text-nowrap">Time</th>
                            <th scope="col">Venue</th>
                            <th scope="col">Zone</th>
                            <th scope="col" class="d-none d-lg-table-cell">Chapters</th>
                            <th scope="col">Active</th>
                            <th scope="col" class="text-nowrap">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($events as $idx => $event): ?>
                            <tr>
                                <td class="text-nowrap text-end text-muted"><?php echo $idx + 1; ?></td>
                                <td><?php echo htmlspecialchars($event['event_name']); ?></td>
                                <td class="text-nowrap">
                                    <?php
                                    if (!empty($event['event_date'])) {
                                        echo htmlspecialchars(date('d-M-Y', strtotime($event['event_date'])));
                                    }
                                    ?>
                                </td>
                                <td class="text-nowrap">
                                    <?php
                                    $time = [];
                                    if (!empty($event['start_time'])) $time[] = $event['start_time'];
                                    if (!empty($event['end_time']))   $time[] = $event['end_time'];
                                    echo htmlspecialchars(implode(' - ', $time));
                                    ?>
                                </td>
                                <td><?php echo htmlspecialchars($event['location']); ?></td>
                                <td><?php echo htmlspecialchars($event['zone'] ?? ''); ?></td>
                                <td class="d-none d-lg-table-cell small"><?php echo htmlspecialchars($event['chapter_names'] ?? '—'); ?></td>
                                <td>
                                    <?php if ((int)$event['is_active'] === 1): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td class="events-actions align-top">
                                    <div class="d-flex flex-wrap gap-1 gap-md-2">
                                        <a href="event_edit.php?event_id=<?php echo (int)$event['event_id']; ?>"
                                           class="btn btn-sm btn-primary">Edit</a>
                                        <a href="event_registrations.php?event_id=<?php echo (int)$event['event_id']; ?>"
                                           class="btn btn-sm btn-outline-info">📋 Registrations</a>
                                        <a href="event_qr_display.php?event_id=<?php echo (int)$event['event_id']; ?>"
                                           class="btn btn-sm btn-outline-dark"
                                           title="Open check-in QR for printing"><span class="d-none d-xl-inline">Print Event QR Code</span><span class="d-xl-none">Print QR</span></a>
                                        <a href="event_attendance.php?event_id=<?php echo (int)$event['event_id']; ?>"
                                           class="btn btn-sm btn-outline-secondary">Attendance</a>
                                        <?php if ((int)$event['att_count'] === 0 && (int)$event['reg_count'] === 0): ?>
                                            <a href="events_list.php?delete_event_id=<?php echo (int)$event['event_id']; ?>"
                                               class="btn btn-sm btn-outline-danger"
                                               onclick="return confirm('Are you sure you want to delete this event?');">
                                                🗑️ Delete
                                            </a>
                                        <?php endif; ?>
                                    </div>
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

<!-- Bootstrap 5 JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

