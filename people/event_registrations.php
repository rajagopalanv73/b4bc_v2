<?php
// event_registrations.php
session_start();
//require 'no_cache.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (empty($_SESSION['b4bc_user'])) {
    header('Location: ..\index.php');
    exit;
}
$username = $_SESSION['b4bc_user'] ?? '';
$parts = explode('_', $username);
$zone = $parts[1] ?? '';
$zone = isset($parts[1]) ? strtoupper($parts[1]) : '';

if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ..\index.php');
    exit;
}

require 'members_db.php'; // $mysqli
require_once __DIR__ . '/event_audit_db.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$message = '';
$selected_event_id = 0;

if (isset($_GET['event_id'])) {
    $selected_event_id = (int) $_GET['event_id'];
} elseif (isset($_POST['event_id'])) {
    $selected_event_id = (int) $_POST['event_id'];
}

$b4bc_logged_in_user = $_SESSION['b4bc_user'] ?? 'unknown';

// Cancel registration / unmark attendance (POST + reason → audit tables)
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && $selected_event_id > 0
    && isset($_POST['audit_action'])
    && in_array($_POST['audit_action'], ['delete_registration', 'unmark_attendance'], true)
) {
    b4bc_ensure_event_audit_tables($mysqli);
    $auditAction = $_POST['audit_action'];
    $mId = (int) ($_POST['audit_member_id'] ?? 0);
    $reason = trim((string) ($_POST['audit_reason'] ?? ''));

    if ($reason === '') {
        $message = 'A reason is required for this action.';
    } elseif ($mId <= 0) {
        $message = 'Invalid member.';
    } else {
        try {
            $mysqli->begin_transaction();
            if ($auditAction === 'delete_registration') {
                $del = $mysqli->prepare('DELETE FROM b4b_event_registrations WHERE event_id = ? AND member_id = ?');
                $del->bind_param('ii', $selected_event_id, $mId);
                $del->execute();
                $n = $del->affected_rows;
                $del->close();
                if ($n > 0) {
                    $log = $mysqli->prepare('
                        INSERT INTO b4b_event_registration_cancellation_log
                            (event_id, member_id, cancelled_at, reason, done_by)
                        VALUES (?, ?, NOW(), ?, ?)
                    ');
                    $log->bind_param('iiss', $selected_event_id, $mId, $reason, $b4bc_logged_in_user);
                    $log->execute();
                    $log->close();
                    $message = 'Registration cancelled successfully.';
                } else {
                    $message = 'No registration row was removed (already removed or not found).';
                }
            } else {
                $del = $mysqli->prepare('DELETE FROM b4b_event_attendance WHERE event_id = ? AND member_id = ?');
                $del->bind_param('ii', $selected_event_id, $mId);
                $del->execute();
                $n = $del->affected_rows;
                $del->close();
                if ($n > 0) {
                    $log = $mysqli->prepare('
                        INSERT INTO b4b_event_attendance_unmark_log
                            (event_id, member_id, unmarked_at, reason, done_by)
                        VALUES (?, ?, NOW(), ?, ?)
                    ');
                    $log->bind_param('iiss', $selected_event_id, $mId, $reason, $b4bc_logged_in_user);
                    $log->execute();
                    $log->close();
                    $message = 'Attendance unmarked successfully.';
                } else {
                    $message = 'No attendance row was removed (already removed or not found).';
                }
            }
            $mysqli->commit();
        } catch (mysqli_sql_exception $e) {
            $mysqli->rollback();
            $message = 'Error: ' . htmlspecialchars($e->getMessage());
        }
    }
}

// Handle actions (Mark Attendance only via GET)
if (isset($_GET['action'], $_GET['member_id']) && $selected_event_id > 0) {
    $action = $_GET['action'];
    $mId = (int) $_GET['member_id'];

    if ($action === 'mark_attendance') {
        try {
            $stmt = $mysqli->prepare("INSERT INTO b4b_event_attendance (event_id, member_id, attended_at) VALUES (?, ?, NOW())");
            $stmt->bind_param('ii', $selected_event_id, $mId);
            $stmt->execute();
            $message = 'Attendance marked successfully.';
            $stmt->close();
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() == 1062) { // duplicate key
                $message = 'Attendance is already marked for this member.';
            } else {
                $message = 'Error: ' . $e->getMessage();
            }
        }
    }
}

// Load active events for dropdown
$events = [];
$res = $mysqli->query("SELECT event_id, event_name, event_date FROM b4b_events WHERE is_active = 1 ORDER BY event_date ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $events[] = $row;
    }
    $res->free();
}

// Summary counts and member list for selected event
$registered_members = [];
$total_registered = 0;
$attendance_marked_count = 0;
if ($selected_event_id > 0) {
    $stmt = $mysqli->prepare("
        SELECT COUNT(*) FROM b4b_event_registrations
        WHERE event_id = ? AND registration_status IN ('registered', 'attended')
    ");
    $stmt->bind_param('i', $selected_event_id);
    $stmt->execute();
    $stmt->bind_result($total_registered);
    $stmt->fetch();
    $stmt->close();

    $stmt = $mysqli->prepare("SELECT COUNT(*) FROM b4b_event_attendance WHERE event_id = ?");
    $stmt->bind_param('i', $selected_event_id);
    $stmt->execute();
    $stmt->bind_result($attendance_marked_count);
    $stmt->fetch();
    $stmt->close();

    // Registered + attended registrations, plus walk-ins (attendance only, no registration row)
    $stmt = $mysqli->prepare("
        SELECT * FROM (
            SELECT 
                m.member_id, m.member_registered_id, m.member_name, m.company, m.business_area, m.phone_number, m.member_zone, m.email_address,
                er.registration_id, er.registration_status, er.created_at AS registered_at,
                ea.attended_at
            FROM b4b_event_registrations er
            JOIN b4b_members m ON m.member_id = er.member_id
            LEFT JOIN b4b_event_attendance ea ON ea.event_id = er.event_id AND ea.member_id = er.member_id
            WHERE er.event_id = ? AND er.registration_status IN ('registered', 'attended')

            UNION ALL

            SELECT 
                m.member_id, m.member_registered_id, m.member_name, m.company, m.business_area, m.phone_number, m.member_zone, m.email_address,
                NULL AS registration_id, 'walk_in' AS registration_status, NULL AS registered_at,
                ea.attended_at
            FROM b4b_event_attendance ea
            JOIN b4b_members m ON m.member_id = ea.member_id
            WHERE ea.event_id = ?
            AND NOT EXISTS (
                SELECT 1 FROM b4b_event_registrations er2
                WHERE er2.event_id = ea.event_id AND er2.member_id = ea.member_id
            )
        ) AS combined
        ORDER BY COALESCE(registered_at, attended_at) ASC, member_name ASC
    ");
    $stmt->bind_param('ii', $selected_event_id, $selected_event_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $registered_members[] = $row;
    }
    $stmt->close();
}
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <title>Event Registrations View</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .nowrap {
            white-space: nowrap;
        }
    </style>
</head>

<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">B4BC</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navcol">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navcol">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item"><a class="nav-link" href="members.php">Members</a></li>
                    <li class="nav-item"><a class="nav-link" href="event_attendance.php">Attendance</a></li>
                    <li class="nav-item"><a class="nav-link active" href="event_registrations.php">Registrations</a>
                    </li>
                    <li class="nav-item"><a class="nav-link" href="event_audit_logs.php">Audit log</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1 class="mb-0">View Event Registrations</h1>
            <a href="events_list.php" class="btn btn-secondary">← Back to Events</a>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-info">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <div class="card mb-4">
            <div class="card-header">Select Event</div>
            <div class="card-body">
                <form method="post" action="event_registrations.php" class="row g-3">
                    <div class="col-md-6">
                        <select name="event_id" class="form-select" required onchange="this.form.submit()">
                            <option value="">-- Select Active Event --</option>
                            <?php foreach ($events as $event): ?>
                                <option value="<?= (int) $event['event_id'] ?>" <?= ($selected_event_id == $event['event_id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($event['event_name'] . ' (' . $event['event_date'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>
        </div>

        <?php if ($selected_event_id > 0): ?>
            <div class="card">
                <div class="card-header d-flex flex-wrap gap-3 align-items-center">
                    <span>Total Registered: <strong><?= (int) $total_registered ?></strong></span>
                    <span>Attendance marked: <strong><?= (int) $attendance_marked_count ?></strong></span>
                    <span class="text-muted small">Listed below: <?= count($registered_members) ?></span>
                </div>
                <div class="card-body p-0">
                    <?php if (count($registered_members) === 0): ?>
                        <div class="p-3 text-muted">No one has registered for this event yet.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-striped table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="nowrap text-end">#</th>
                                        <th class="nowrap">Member ID</th>
                                        <th>Name</th>
                                        <th>Business Name</th>
                                        <th>Phone</th>
                                        <th>Zone</th>
                                        <th>Registered At</th>
                                        <th>Attendance</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($registered_members as $idx => $row): ?>
                                        <tr>
                                            <td class="nowrap text-end text-muted">
                                                <?= $idx + 1 ?>
                                            </td>
                                            <td class="nowrap">
                                                <?= htmlspecialchars($row['member_registered_id']) ?>
                                            </td>
                                            <td class="nowrap">
                                                <?= htmlspecialchars($row['member_name']) ?>
                                            </td>
                                            <td>
                                                <?= htmlspecialchars($row['company']) ?>
                                            </td>
                                            <td>
                                                <?= htmlspecialchars($row['phone_number']) ?>
                                            </td>
                                            <td>
                                                <?= htmlspecialchars($row['member_zone'] ?? '') ?>
                                            </td>
                                            <td>
                                                <?= htmlspecialchars($row['registered_at']) ?>
                                            </td>
                                            <td>
                                                <?php if (($row['registration_status'] ?? '') === 'walk_in'): ?>
                                                    <span class="badge bg-info text-dark">Walk-in</span>
                                                <?php elseif (!empty($row['attended_at'])): ?>
                                                    <span class="badge bg-success">Attended</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Pending</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="nowrap">
                                                <?php $is_walk_in = (($row['registration_status'] ?? '') === 'walk_in'); ?>
                                                <?php if (empty($row['attended_at'])): ?>
                                                    <a href="event_registrations.php?event_id=<?= $selected_event_id ?>&member_id=<?= $row['member_id'] ?>&action=mark_attendance"
                                                        class="btn btn-sm btn-success">Mark Attendance</a>
                                                <?php else: ?>
                                                    <button type="button" class="btn btn-sm btn-outline-warning b4bc-audit-open"
                                                            data-action="unmark_attendance"
                                                            data-member-id="<?= (int) $row['member_id'] ?>"
                                                            data-label="Unmark attendance"
                                                            data-bs-toggle="modal" data-bs-target="#b4bcAuditModal">Unmark</button>
                                                <?php endif; ?>
                                                <?php if (!$is_walk_in): ?>
                                                    <button type="button" class="btn btn-sm btn-outline-danger ms-1 b4bc-audit-open"
                                                            data-action="delete_registration"
                                                            data-member-id="<?= (int) $row['member_id'] ?>"
                                                            data-label="Cancel registration"
                                                            data-bs-toggle="modal" data-bs-target="#b4bcAuditModal">Cancel Reg</button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="mt-4">
            <a href="events_list.php" class="btn btn-secondary">← Back to Events</a>
        </div>

    </div>

    <?php if ($selected_event_id > 0): ?>
        <div class="modal fade" id="b4bcAuditModal" tabindex="-1" aria-labelledby="b4bcAuditModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form method="post" action="event_registrations.php">
                        <input type="hidden" name="event_id" value="<?= (int) $selected_event_id ?>">
                        <input type="hidden" name="audit_action" id="b4bc_audit_action" value="">
                        <input type="hidden" name="audit_member_id" id="b4bc_audit_member_id" value="">
                        <div class="modal-header">
                            <h2 class="modal-title fs-5" id="b4bcAuditModalLabel">Confirm action</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="small text-muted mb-2" id="b4bc_audit_intro"></p>
                            <label class="form-label" for="b4bc_audit_reason">Reason <span class="text-danger">*</span></label>
                            <textarea class="form-control" name="audit_reason" id="b4bc_audit_reason" rows="3" required maxlength="512"
                                      placeholder="Enter why this change is being made"></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                            <button type="submit" class="btn btn-primary" id="b4bc_audit_submit">Confirm</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <script>
            document.querySelectorAll('.b4bc-audit-open').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    document.getElementById('b4bc_audit_action').value = btn.getAttribute('data-action') || '';
                    document.getElementById('b4bc_audit_member_id').value = btn.getAttribute('data-member-id') || '';
                    var label = btn.getAttribute('data-label') || 'this action';
                    document.getElementById('b4bcAuditModalLabel').textContent = label;
                    document.getElementById('b4bc_audit_intro').textContent =
                        'You are about to: ' + label + '. This will be recorded with your username and a timestamp.';
                    document.getElementById('b4bc_audit_reason').value = '';
                });
            });
        </script>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>